<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 리소스 설정 형식 변환 (분할형 ↔ 통합형)
 *
 * module/cli resource_to_merged·resource_to_split 이 쓴다. 웹 요청에서는 로드하지 않는다.
 * - 분할형 → 통합형: 분할형 파일에서 해당 엔티티의 설정 문장·항목을 지우고 resources/{클래스}.php 를 만든다
 * - 통합형 → 분할형: resources/{클래스}.php 의 섹션을 분할형 파일 끝에 설정 문장으로 붙이고 파일을 지운다
 * 메뉴 트리({flag}_nav_config.php)는 두 형식 모두 같은 곳에 있으므로 옮기지 않는다 (통합형 nav 는 예외적으로 안내만).
 *
 * 분할형 파일 편집은 PHP 토큰 단위로 한다: `$config['키'] = …;` 문장과,
 * `$config['route_config'] = [ '클래스' => […], … ];` 안의 항목을 찾아 지운다.
 */
class Resource_converter
{
    /** 엔티티 설정 종류 → 분할형 파일 이름의 종류 부분 ({flag}_{이것}_config.php). 탭 정의는 form 파일에 둔다 */
    public const KIND_FILES = ['route' => 'route', 'form' => 'form', 'list' => 'list', 'filter' => 'filter', 'view' => 'view', 'excel' => 'excel', 'tabs' => 'form', 'public' => 'public'];

    /* --------------------------------------------------------------- */
    /* PHP 배열 내보내기                                                 */
    /* --------------------------------------------------------------- */

    /**
     * 설정 값을 `[ ... ]` 형식의 PHP 코드로 만든다 (들여쓰기 4칸, 문자열은 작은따옴표).
     */
    public function exportValue($value, int $level = 0): string
    {
        if(is_array($value)) {
            if(!count($value)) return '[]';
            $indent = str_repeat('    ', $level + 1);
            $isList = array_keys($value) === range(0, count($value) - 1);
            $lines = [];
            foreach ($value as $key => $item) {
                $prefix = $isList ? '' : var_export($key, true).' => ';
                $lines[] = $indent.$prefix.$this->exportValue($item, $level + 1).',';
            }
            return "[\n".implode("\n", $lines)."\n".str_repeat('    ', $level).']';
        }
        if(is_bool($value)) return $value ? 'true' : 'false';
        if(is_null($value)) return 'null';
        return var_export($value, true);
    }

    /* --------------------------------------------------------------- */
    /* 분할형 파일 편집 (토큰 단위)                                       */
    /* --------------------------------------------------------------- */

    /**
     * 토큰 목록 [id, text, start, end] (start·end 는 바이트 위치)
     */
    protected function tokens(string $code): array
    {
        $result = [];
        $pos = 0;
        foreach (token_get_all($code) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $result[] = ['id' => is_array($token) ? $token[0] : null, 'text' => $text, 'start' => $pos, 'end' => $pos + strlen($text)];
            $pos += strlen($text);
        }
        return $result;
    }

    protected function isSpace(array $token): bool
    {
        return in_array($token['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
    }

    protected function unquote(string $text): ?string
    {
        if(strlen($text) >= 2 && ($text[0] === "'" || $text[0] === '"') && substr($text, -1) === $text[0]) {
            return stripcslashes(substr($text, 1, -1));
        }
        return null;
    }

    /**
     * 최상위 `$config['a']['b'] = 값;` 문장 목록.
     * 각 항목: keys(['a','b']), start(줄 시작), end(문장 끝 줄바꿈 다음), valueStart·valueEnd(토큰 번호), isConditional(`if(…) $config[…] = …;` 처럼 앞에 조건이 붙음)
     */
    public function findConfigStatements(string $code): array
    {
        $tokens = $this->tokens($code);
        $count = count($tokens);
        $statements = [];
        $depth = 0;

        for($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if(in_array($t['text'], ['[', '(', '{'], true)) { $depth++; continue; }
            if(in_array($t['text'], [']', ')', '}'], true)) { $depth--; continue; }
            if($depth !== 0 || $t['id'] !== T_VARIABLE || $t['text'] !== '$config') continue;

            // $config ['a'] ['b'] … =
            $keys = [];
            $j = $i + 1;
            while($j + 2 < $count && $tokens[$j]['text'] === '[' && $tokens[$j + 1]['id'] === T_CONSTANT_ENCAPSED_STRING && $tokens[$j + 2]['text'] === ']') {
                $keys[] = $this->unquote($tokens[$j + 1]['text']);
                $j += 3;
            }
            while($j < $count && $this->isSpace($tokens[$j])) $j++;
            if(!count($keys) || $j >= $count || $tokens[$j]['text'] !== '=') continue;

            $valueStart = $j + 1;
            $d = 0;
            for($k = $valueStart; $k < $count; $k++) {
                $text = $tokens[$k]['text'];
                if(in_array($text, ['[', '(', '{'], true)) $d++;
                elseif(in_array($text, [']', ')', '}'], true)) $d--;
                elseif($text === ';' && $d === 0) break;
            }
            if($k >= $count) continue;

            $start = $this->lineStart($code, $t['start']);
            $end = $this->afterLine($code, $tokens[$k]['end']);
            $statements[] = ['keys' => $keys, 'start' => $start, 'end' => $end, 'valueStart' => $valueStart, 'valueEnd' => $k, 'isConditional' => !$this->startsStatement($tokens, $i)];
            $i = $k;
        }

        return $statements;
    }

    /**
     * 문장 값(배열 리터럴) 바로 안쪽에서 `'키' => 값,` 항목의 범위 [start, end] (줄 단위). 없으면 null.
     */
    public function findArrayElement(string $code, array $statement, string $elementKey): ?array
    {
        $tokens = $this->tokens($code);
        $depth = 0;
        $elementStart = null;

        for($i = $statement['valueStart']; $i < $statement['valueEnd']; $i++) {
            $t = $tokens[$i];
            if(in_array($t['text'], ['[', '(', '{'], true)) { $depth++; continue; }
            if(in_array($t['text'], [']', ')', '}'], true)) {
                $depth--;
                if($depth === 0 && $elementStart !== null) return [$elementStart, $this->lineStart($code, $t['start'])];
                continue;
            }
            if($depth !== 1) continue;

            if($elementStart !== null && $t['text'] === ',') {
                return [$elementStart, $this->afterLine($code, $t['end'])];
            }
            if($elementStart === null && $t['id'] === T_CONSTANT_ENCAPSED_STRING && $this->unquote($t['text']) === $elementKey) {
                $j = $i + 1;
                while($this->isSpace($tokens[$j])) $j++;
                if($tokens[$j]['id'] === T_DOUBLE_ARROW) $elementStart = $this->lineStart($code, $t['start']);
            }
        }
        return null;
    }

    /* --------------------------------------------------------------- */
    /* 파일에 적힌 값 읽기 (resource_export, resource_apply)              */
    /* 범위는 findConfigStatements 처럼 토큰 번호 valueStart·valueEnd      */
    /* --------------------------------------------------------------- */

    /** 통합형 파일의 `return 값;` 의 값. return 이 하나가 아니거나 조건이 붙었으면 null */
    public function findReturnValue(string $code): ?array
    {
        $tokens = $this->tokens($code);
        $returns = array_keys(array_column($tokens, 'id'), T_RETURN, true);
        if(count($returns) !== 1 || !$this->startsStatement($tokens, $returns[0])) return null;

        $end = $returns[0] + 1;
        while($end < count($tokens) && $tokens[$end]['text'] !== ';' && $tokens[$end]['id'] !== T_CLOSE_TAG) $end++;
        return ['valueStart' => $returns[0] + 1, 'valueEnd' => $end];
    }

    /** 배열 리터럴 안에서 키를 차례로 따라간 값. 같은 키가 둘이면 PHP 처럼 뒤의 것. 없거나 중간이 배열 리터럴이 아니면 null */
    public function findValue(string $code, array $range, array $path): ?array
    {
        $tokens = $this->tokens($code);
        foreach ($path as $key) {
            $range = $this->findElementValue($tokens, $range, (string)$key);
            if($range === null) return null;
        }
        return $range;
    }

    protected function findElementValue(array $tokens, array $range, string $key): ?array
    {
        $i = $range['valueStart'];
        while($i < $range['valueEnd'] && ($this->isSpace($tokens[$i]) || $tokens[$i]['id'] === T_ARRAY)) $i++;
        if(!in_array($tokens[$i]['text'], ['[', '('], true)) return null;

        $depth = 0;
        $start = $found = null;
        for(; $i < $range['valueEnd']; $i++) {
            $t = $tokens[$i];
            if(in_array($t['text'], ['[', '(', '{'], true)) $depth++;
            if(in_array($t['text'], [']', ')', '}'], true)) $depth--;
            if($start !== null && ($depth === 0 || ($depth === 1 && $t['text'] === ','))) {
                $found = ['valueStart' => $start, 'valueEnd' => $i];
                $start = null;
            }
            if($depth === 0) break;
            if($depth !== 1 || $start !== null || $t['id'] !== T_CONSTANT_ENCAPSED_STRING || $this->unquote($t['text']) !== $key) continue;
            $j = $i + 1;
            while($this->isSpace($tokens[$j])) $j++;
            if($tokens[$j]['id'] === T_DOUBLE_ARROW) $start = ($i = $j) + 1;
        }
        // 짝 뒤에 무엇이 더 있으면(`[…] + [… ]`) 배열 리터럴이 아니다
        for($i++; $i < $range['valueEnd']; $i++) if(!$this->isSpace($tokens[$i])) return null;
        return $found;
    }

    /**
     * 값에서 글자·숫자·true·false·null·배열이 아닌 것(상수·함수·변수·연산·닫힘 함수): [['line' => , 'text' => ], …]. 없으면 [].
     * 이런 값은 실행할 때 정해지므로 내보내면 .env 값이 굳고, 다시 쓰면 계산식이 사라진다. 화면 JSON 을 내보낼 때와 적용할 때 같은 판정을 쓴다
     */
    public function findComputed(string $code, array $range): array
    {
        $scalars = [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER];
        $found = [];
        $previous = null;
        foreach (array_slice($this->tokens($code), $range['valueStart'], $range['valueEnd'] - $range['valueStart']) as $t) {
            if($this->isSpace($t)) continue;
            $isValuePlace = in_array($previous, [null, '[', '(', ',', '=>'], true);
            switch(true) {
                case in_array($t['id'], $scalars, true): $isLiteral = $isValuePlace || $previous === '-'; break;
                case $t['id'] === T_STRING: $isLiteral = $isValuePlace && in_array(strtolower($t['text']), ['true', 'false', 'null'], true); break;
                case $t['id'] === T_ARRAY: case $t['text'] === '[': case $t['text'] === '-': $isLiteral = $isValuePlace; break;
                case $t['text'] === '(': $isLiteral = $previous === 'array'; break;
                // 변수가 든 heredoc 은 안에 변수 토큰이 따로 나온다
                case in_array($t['id'], [T_START_HEREDOC, T_ENCAPSED_AND_WHITESPACE, T_END_HEREDOC, T_DOUBLE_ARROW], true): $isLiteral = true; break;
                default: $isLiteral = in_array($t['text'], [']', ')', ','], true);
            }
            if(!$isLiteral) $found[] = ['line' => $this->lineOf($code, $t['start']), 'text' => $t['text']];
            $previous = strtolower($t['text']);
        }
        return $found;
    }

    /** 파일에 적힌 값. findComputed 가 비었을 때만 부른다 — 글자·숫자·배열뿐인 코드만 실행한다 */
    public function readLiteral(string $code, array $range)
    {
        if(count($this->findComputed($code, $range))) throw new LogicException('not a literal value');
        $text = implode('', array_column(array_slice($this->tokens($code), $range['valueStart'], $range['valueEnd'] - $range['valueStart']), 'text'));
        return eval("return {$text}\n;");
    }

    /** 값이 시작하는 줄 번호 */
    public function valueLine(string $code, array $range): int
    {
        $tokens = $this->tokens($code);
        $i = $range['valueStart'];
        while($i < $range['valueEnd'] - 1 && $this->isSpace($tokens[$i])) $i++;
        return $this->lineOf($code, $tokens[$i]['start']);
    }

    /* --------------------------------------------------------------- */
    /* 파일에 적힌 값 고치기 (resource_apply)                              */
    /* 고칠 자리: ['start', 'end'(바이트 위치), 'text', 'path', 'comments'(사라지는 주석)] */
    /* --------------------------------------------------------------- */

    /**
     * range 의 값을 $old 에서 $new 로 바꾸는 가장 작은 자리들. 같은 값은 건드리지 않는다.
     * 이름 있는 배열은 바뀐 키만, 목록은 항목 수와 항목의 id·field 가 같을 때 바뀐 항목만 고치고, 나머지는 그 배열을 새로 적는다.
     * @throws RuntimeException 새로 적을 자리가 계산하는 값이거나 $old 와 다르게 적혀 있을 때, PHP 값으로 적을 수 없는 값일 때
     */
    public function findEdits(string $code, array $range, $old, $new, array $path = []): array
    {
        if($old === $new) return [];
        $tokens = $this->tokens($code);
        if(is_array($old) && is_array($new) && count($old) && count($new)) {
            $edits = $this->findElementEdits($code, $tokens, $range, $old, $new, $path);
            if($edits !== null) return $edits;
        }

        $name = $this->pathLabel($path);
        if(count($this->findComputed($code, $range))) throw new RuntimeException("{$name} is computed in the file (line {$this->valueLine($code, $range)}) and cannot be replaced");
        if($this->readLiteral($code, $range) !== $old) throw new RuntimeException("{$name} is changed by other code after line {$this->valueLine($code, $range)}");
        $start = $this->valueStart($tokens, $range);
        $end = $this->valueEnd($tokens, $range);
        return [$this->edit($tokens, $start, $end, $this->literal($new, $this->indentLevel($code, $start), $path), $path)];
    }

    /** 고칠 자리를 모두 넣은 코드 */
    public function applyEdits(string $code, array $edits): string
    {
        $order = [];
        foreach ($edits as $index => $edit) $order[] = [$edit['start'], $edit['end'], $index];
        sort($order);
        $result = '';
        $pos = 0;
        foreach ($order as [$start, $end, $index]) {
            if($start < $pos) throw new LogicException('overlapping edits');
            $result .= substr($code, $pos, $start - $pos).$edits[$index]['text'];
            $pos = $end;
        }
        return $result.substr($code, $pos);
    }

    /** exportValue 한 글이 글자·숫자·배열뿐이고 다시 읽어 같은 값일 때만 돌려준다. 아니면(NUL 글자, 무한대 등) 예외 */
    public function literal($value, int $level = 0, array $path = []): string
    {
        $text = $this->exportValue($value, $level);
        $code = "<?php return {$text};";
        $range = $this->findReturnValue($code);
        if($range === null || count($this->findComputed($code, $range)) || $this->readLiteral($code, $range) !== $value) {
            throw new RuntimeException($this->pathLabel($path).' has a value that cannot be written as plain PHP');
        }
        return $text;
    }

    protected function pathLabel(array $path): string
    {
        return preg_replace('/\p{C}/u', '?', implode('.', $path)) ?? '?';
    }

    /** 배열 안에서 바뀐 항목만 고칠 자리. 그렇게 고칠 수 없는 모양이면 null */
    protected function findElementEdits(string $code, array $tokens, array $range, array $old, array $new, array $path): ?array
    {
        $array = $this->readElements($tokens, $range);
        if($array === null || array_keys($array['elements']) !== array_keys($old)) return null;

        $added = array_diff_key($new, $old);
        $removed = array_diff_key($old, $new);
        $kept = array_intersect_key($new, $old);
        if(!count($kept) || array_keys($kept) !== array_keys(array_intersect_key($old, $new))) return null;
        if($array['isList']) {
            if(count($added) || count($removed)) return null;
            foreach ($kept as $key => $item) if(!$this->isSameItem($old[$key], $item)) return null;
        }

        $isMultiLine = $this->startsLine($code, $tokens[$array['close']]['start']);
        foreach ($array['elements'] as $element) $isMultiLine = $isMultiLine && $this->startsLine($code, $tokens[$element['start']]['start']);
        if(count($removed) && !$isMultiLine) return null;

        $edits = [];
        foreach ($kept as $key => $item) $edits = array_merge($edits, $this->findEdits($code, $array['elements'][$key], $old[$key], $item, array_merge($path, [$key])));

        foreach ($removed as $key => $item) {
            $element = $array['elements'][$key];
            $end = $this->afterElementLine($code, $element['comma'] === null ? $this->valueEnd($tokens, $element) : $tokens[$element['comma']]['end']);
            if($end === null) return null;
            $edits[] = $this->edit($tokens, $this->lineStart($code, $tokens[$element['start']]['start']), $end, '', array_merge($path, [$key]));
        }

        // 새 키는 받은 순서에서 바로 앞에 있는 키 뒤에 적는다
        $previous = null;
        $groups = [];
        foreach ($new as $key => $item) {
            if(array_key_exists($key, $old)) $previous = $key;
            else $groups[] = [$previous, $key, $item];
        }
        $first = reset($array['elements']);
        $indent = $this->indent($code, $tokens[$first['start']]['start']);
        $commas = [];
        foreach ($groups as [$previous, $key, $item]) {
            $element = $previous === null ? null : $array['elements'][$previous];
            $itemPath = array_merge($path, [$key]);
            $text = var_export($key, true).' => ';
            $anchor = $element === null ? $tokens[$array['open']]['end'] : ($element['comma'] === null ? $this->valueEnd($tokens, $element) : $tokens[$element['comma']]['end']);
            $nextLine = $isMultiLine ? $this->afterElementLine($code, $anchor) : null;
            if($nextLine !== null) {
                if($element !== null && $element['comma'] === null && !isset($commas[$previous])) {
                    $commas[$previous] = true;
                    $edits[] = $this->edit($tokens, $anchor, $anchor, ',', $itemPath);
                }
                $edits[] = $this->edit($tokens, $nextLine, $nextLine, $indent.$text.$this->literal($item, $this->indentLevel($code, $tokens[$first['start']]['start']), $itemPath).",\n", $itemPath);
                continue;
            }
            $pos = $element === null ? $tokens[$first['start']]['start'] : $this->valueEnd($tokens, $element);
            $text .= $this->literal($item, $this->indentLevel($code, $pos), $itemPath);
            $edits[] = $this->edit($tokens, $pos, $pos, $element === null ? $text.', ' : ', '.$text, $itemPath);
        }
        return $edits;
    }

    /**
     * 배열 리터럴의 항목들: ['open', 'close', 'isList'(키 없는 항목이 있음), 'elements' => [키 => ['start', 'valueStart', 'valueEnd', 'comma'], …]] (모두 토큰 번호).
     * 배열 리터럴이 아니거나, 키를 글자로 알 수 없거나(상수·펼치기), 같은 키가 둘이면 null
     */
    protected function readElements(array $tokens, array $range): ?array
    {
        $i = $range['valueStart'];
        while($i < $range['valueEnd'] && ($this->isSpace($tokens[$i]) || $tokens[$i]['id'] === T_ARRAY)) $i++;
        if($i >= $range['valueEnd'] || !in_array($tokens[$i]['text'], ['[', '('], true)) return null;

        $result = ['open' => $i, 'close' => null, 'isList' => false, 'elements' => []];
        $depth = 0;
        $start = $arrow = null;
        for(; $i < $range['valueEnd']; $i++) {
            $t = $tokens[$i];
            $isBracket = $t['id'] === null || in_array($t['id'], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true);
            $isClose = $isBracket && in_array($t['text'], [']', ')', '}'], true);
            if($isClose) $depth--;
            if($start !== null && ($depth === 0 || ($depth === 1 && $t['text'] === ','))) {
                $key = $this->elementKey($tokens, $start, $arrow, $result['elements']);
                if($key === null || array_key_exists($key, $result['elements'])) return null;
                if($arrow === null) $result['isList'] = true;
                $result['elements'][$key] = ['start' => $start, 'valueStart' => $arrow === null ? $start : $arrow + 1, 'valueEnd' => $i, 'comma' => $depth === 0 ? null : $i];
                $start = $arrow = null;
            }elseif($depth === 1 && !$isClose && !$this->isSpace($t)) {
                if($start === null) $start = $i;
                elseif($arrow === null && $t['id'] === T_DOUBLE_ARROW) $arrow = $i;
            }
            if($depth === 0 && $isClose) { $result['close'] = $i; break; }
            if($isBracket && in_array($t['text'], ['[', '(', '{', '${'], true)) $depth++;
        }
        if($result['close'] === null) return null;
        for($i = $result['close'] + 1; $i < $range['valueEnd']; $i++) if(!$this->isSpace($tokens[$i])) return null;
        return $result;
    }

    /** 항목의 키(PHP 가 바꾸는 대로 '1' 은 1). 글자·정수 하나로 적은 키만 읽는다 */
    protected function elementKey(array $tokens, int $start, ?int $arrow, array $elements)
    {
        if($arrow === null) {
            if($tokens[$start]['id'] === T_ELLIPSIS) return null;
            $numbers = array_filter(array_keys($elements), 'is_int');
            return count($numbers) ? max(0, max($numbers) + 1) : 0;
        }
        $key = array_values(array_filter(array_slice($tokens, $start, $arrow - $start), function ($token) { return !$this->isSpace($token); }));
        if(count($key) !== 1 || !in_array($key[0]['id'], [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER], true)) return null;
        return array_keys([eval("return {$key[0]['text']};") => 0])[0];
    }

    /** 목록의 같은 항목인지. 다른 항목이면 그 자리의 주석이 엉뚱한 항목에 붙으므로 안쪽을 고치지 않는다 */
    protected function isSameItem($old, $new): bool
    {
        if(!is_array($old) || !is_array($new)) return true;
        foreach (['id', 'field'] as $key) if(isset($old[$key], $new[$key]) && $old[$key] !== $new[$key]) return false;
        return true;
    }

    protected function edit(array $tokens, int $start, int $end, string $text, array $path): array
    {
        $comments = [];
        $line = 1;
        foreach ($tokens as $token) {
            if($token['start'] >= $end) break;
            if($token['start'] >= $start && in_array($token['id'], [T_COMMENT, T_DOC_COMMENT], true)) $comments[] = ['line' => $line, 'text' => trim($token['text'])];
            $line += substr_count($token['text'], "\n");
        }
        return ['start' => $start, 'end' => $end, 'text' => $text, 'path' => $path, 'comments' => $comments];
    }

    /** 앞뒤 공백·주석을 뺀 값의 시작 (바이트 위치) */
    protected function valueStart(array $tokens, array $range): int
    {
        $i = $range['valueStart'];
        while($i < $range['valueEnd'] - 1 && $this->isSpace($tokens[$i])) $i++;
        return $tokens[$i]['start'];
    }

    protected function valueEnd(array $tokens, array $range): int
    {
        $i = $range['valueEnd'] - 1;
        while($i > $range['valueStart'] && $this->isSpace($tokens[$i])) $i--;
        return $tokens[$i]['end'];
    }

    /** 그 뒤로 줄 끝까지 빈칸이나 한 줄 주석뿐이면 다음 줄의 시작, 아니면 null */
    protected function afterElementLine(string $code, int $pos): ?int
    {
        return preg_match('~\G[ \t]*(?:(?://|#)[^\r\n]*|/\*(?:(?!\*/)[^\r\n])*\*/[ \t]*)?\r?\n~', $code, $match, 0, $pos) ? $pos + strlen($match[0]) : null;
    }

    protected function startsLine(string $code, int $pos): bool
    {
        return trim(substr($code, $start = $this->lineStart($code, $pos), $pos - $start)) === '';
    }

    /** 그 줄의 들여쓰기 */
    protected function indent(string $code, int $pos): string
    {
        $start = $this->lineStart($code, $pos);
        return substr($code, $start, strspn($code, " \t", $start));
    }

    protected function indentLevel(string $code, int $pos): int
    {
        return intdiv(strlen(str_replace("\t", '    ', $this->indent($code, $pos))), 4);
    }

    protected function lineOf(string $code, int $pos): int
    {
        return substr_count($code, "\n", 0, $pos) + 1;
    }

    /** 문장의 첫 토큰인지. 아니면 `if(…)` 같은 것이 앞에 붙어 있다 */
    protected function startsStatement(array $tokens, int $i): bool
    {
        do $i--; while($i >= 0 && $this->isSpace($tokens[$i]));
        return $i < 0 || $tokens[$i]['id'] === T_OPEN_TAG || in_array($tokens[$i]['text'], [';', '}'], true);
    }

    protected function lineStart(string $code, int $pos): int
    {
        $nl = strrpos(substr($code, 0, $pos), "\n");
        return $nl === false ? 0 : $nl + 1;
    }

    protected function afterLine(string $code, int $pos): int
    {
        $nl = strpos($code, "\n", $pos);
        return $nl === false ? strlen($code) : $nl + 1;
    }

    /**
     * 분할형 파일 내용에서 엔티티 설정을 지운다.
     *   $configKeys : 지울 최상위 키 (예: form_projects_config)
     *   $routeKey   : route_config 안에서 지울 클래스 키 ('' 이면 안 지움)
     * 돌려주는 값: [바뀐 내용, 지운 항목 설명 목록]
     */
    public function removeEntity(string $code, array $configKeys, string $routeKey = ''): array
    {
        $ranges = [];
        $removed = [];

        foreach ($this->findConfigStatements($code) as $statement) {
            $keys = $statement['keys'];
            if(count($keys) === 1 && in_array($keys[0], $configKeys, true)) {
                $ranges[] = [$statement['start'], $statement['end']];
                $removed[] = "\$config['{$keys[0]}']";
            }
            if($routeKey !== '' && $keys[0] === 'route_config') {
                if(count($keys) === 2 && $keys[1] === $routeKey) {
                    $ranges[] = [$statement['start'], $statement['end']];
                    $removed[] = "\$config['route_config']['{$routeKey}']";
                }elseif(count($keys) === 1 && ($range = $this->findArrayElement($code, $statement, $routeKey))) {
                    $ranges[] = $range;
                    $removed[] = "route_config['{$routeKey}'] 항목";
                }
            }
        }

        // resource_to_split 가 붙인 표시 주석이 바로 위에 있으면 같이 지운다
        foreach ($ranges as $idx => [$start, $end]) {
            $prevStart = $this->lineStart($code, max(0, $start - 1));
            $prevLine = substr($code, $prevStart, $start - $prevStart);
            if($start > 0 && preg_match('#^\s*//.*resource_to_split#u', $prevLine)) $ranges[$idx][0] = $prevStart;
        }

        usort($ranges, function ($a, $b) { return $b[0] <=> $a[0]; });
        foreach ($ranges as [$start, $end]) $code = substr($code, 0, $start).substr($code, $end);

        return [$code, $removed];
    }

    /**
     * 분할형 파일 끝에 설정 문장을 붙인다.
     *   $statements : ['$config[\'form_x_config\']' => 값, …] 형태가 아니라 [[키 목록], 값] 목록
     */
    public function appendStatements(string $code, array $statements, string $comment): string
    {
        $code = rtrim($code)."\n\n// {$comment}\n";
        foreach ($statements as [$keys, $value]) {
            $target = '$config'.implode('', array_map(function ($key) { return '['.var_export($key, true).']'; }, $keys));
            $code .= $target.' = '.$this->exportValue($value).";\n";
        }
        return $code;
    }

    /**
     * 통합형 파일 내용
     */
    public function mergedFileContent(string $class, array $data): string
    {
        return "<?php\ndefined('BASEPATH') OR exit('No direct script access allowed');\n\n"
            ."// 통합형 리소스 설정: {$class} (형식은 docs/builder/resources.md)\n"
            ."return ".$this->exportValue($data).";\n";
    }

    /**
     * 새 분할형 파일 내용 (해당 종류 파일이 없을 때)
     */
    public function newSplitFileContent(): string
    {
        return "<?php\ndefined('BASEPATH') OR exit('No direct script access allowed');\n";
    }
}
