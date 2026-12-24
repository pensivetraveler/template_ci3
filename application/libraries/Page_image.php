<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 시각 빌더에서 올리는 이미지의 검사·정리와 주소 (빌더-224, docs/builder/v6-visual-builder.md 9장 V5). DB·권한·저장은 controllers/api/PageImages.php
 *
 * 그림을 풀지 않고 파일의 구조만 읽는다. 다시 그리면 움직이는 GIF·색 프로필·화질을 잃고, 큰 이미지가 서버의 메모리를 쓴다.
 * 화면에 필요한 조각만 남기므로 위치·기기·메모 같은 정보와 파일 뒤에 붙인 내용은 사라진다.
 */
class Page_image
{
    /** 편집기에서 올린 것만 이 폴더에 있다. 고르기 목록이 다른 업로드와 구별하는 기준이라 다른 곳에서 쓰지 않는다 */
    const DIR = 'public/uploads/pageImages/';
    /** page_apply 가 위의 이미지를 복사해 넣는 곳. git 으로 배포한다 */
    const PAGE_DIR = 'public/assets/web/img/pages/';
    const TYPES = ['gif' => 'gif', 'jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png'];
    /** 블록의 width·height 가 받는 가장 큰 값 */
    const MAX_SIDE = 10000;
    /** 방문자의 브라우저가 풀 크기. 48MP 휴대폰 사진까지 받는다 */
    const MAX_PIXELS = 50000000;

    /** 올릴 수 있는 확장자. 업로드 설정이 더 넓어도 정리할 줄 아는 형식만 */
    public static function extensions(array $config): array
    {
        return array_values(array_intersect(array_keys(self::TYPES), explode('|', strtolower((string)($config['allowed_types'] ?? '')))));
    }

    /** 올릴 수 있는 바이트 수. 업로드 설정(KB)과 서버 한도 가운데 작은 것 */
    public static function maxBytes(array $config): int
    {
        // 0 은 한도 없음
        $limits = array_filter([(int)($config['max_size'] ?? 0) * 1024, UPLOAD_MAX_FILESIZE]);
        return count($limits) ? min($limits) : PHP_INT_MAX;
    }

    /**
     * 내용을 검사하고 정리한다
     * @return array ['error' => type(그 형식이 아님)|pixels|broken] 또는 ['bytes', 'width', 'height'] (사진의 방향대로 보이는 크기)
     */
    public static function read(string $bytes, string $extension): array
    {
        $kind = self::TYPES[$extension] ?? '';
        $size = @getimagesizefromstring($bytes);
        if($kind === '' || !$size || $size['mime'] !== "image/{$kind}") return ['error' => 'type'];
        [$width, $height] = $size;
        if($width < 1 || $height < 1) return ['error' => 'broken'];
        if(max($width, $height) > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) return ['error' => 'pixels'];

        $turn = 1;
        $clean = $kind === 'jpeg' ? self::cleanJpeg($bytes, $turn) : ($kind === 'png' ? self::cleanPng($bytes) : self::cleanGif($bytes));
        // 정리한 것이 같은 그림인지. 크기를 두 번 적어 검사를 피한 파일도 여기서 걸린다
        if($clean === null || array_slice(@getimagesizefromstring($clean) ?: [], 0, 3) !== array_slice($size, 0, 3)) return ['error' => 'broken'];
        return ['bytes' => $clean, 'width' => $turn > 4 ? $height : $width, 'height' => $turn > 4 ? $width : $height];
    }

    /** JPEG: 그림·색 프로필(ICC)·색 변환(Adobe)만 남긴다. 방향은 그것만 담은 EXIF 로 다시 적는다 */
    private static function cleanJpeg(string $bytes, int &$turn): ?string
    {
        $parts = '';
        $frames = 0;
        $end = strlen($bytes);
        for ($at = 2; $at + 4 <= $end || substr($bytes, $at, 2) === "\xFF\xD9";) {
            if($bytes[$at] !== "\xFF") return null;
            $marker = ord($bytes[$at + 1]);
            // 채움 바이트
            if($marker === 0xFF) { $at++; continue; }
            if($marker === 0xD9) return $frames === 1 ? "\xFF\xD8".self::turnSegment($turn).$parts."\xFF\xD9" : null;
            $length = unpack('n', $bytes, $at + 2)[1];
            $next = $at + 2 + $length;
            if($length < 2 || $next > $end) return null;
            $body = substr($bytes, $at + 4, $length - 2);

            if($marker === 0xE1 && strncmp($body, "Exif\0\0", 6) === 0) $turn = self::readTurn(substr($body, 6));
            if($marker >= 0xC0 && $marker <= 0xCF && !in_array($marker, [0xC4, 0xC8, 0xCC], true)) $frames++;
            // JFIF 는 해상도까지만(뒤에 작은 그림이 올 수 있다)
            $isKept = ($marker >= 0xC0 && $marker <= 0xCF) || ($marker >= 0xDA && $marker <= 0xDD)
                || ($marker === 0xE0 && $length === 16 && strncmp($body, "JFIF\0", 5) === 0)
                || ($marker === 0xE2 && strncmp($body, "ICC_PROFILE\0", 12) === 0)
                || ($marker === 0xEE && strncmp($body, 'Adobe', 5) === 0);
            // 그림 자료는 다음 표시까지. FF00 과 RST(D0~D7)는 자료의 일부다
            if($marker === 0xDA) {
                if(!preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $bytes, $match, PREG_OFFSET_CAPTURE, $next)) return null;
                $next = $match[0][1];
            }
            if($isKept) $parts .= substr($bytes, $at, $next - $at);
            $at = $next;
        }
        return null;
    }

    /** EXIF(TIFF)의 첫 목록에 적힌 방향 1~8. 없거나 읽을 수 없으면 1 */
    private static function readTurn(string $tiff): int
    {
        $isLittle = strncmp($tiff, 'II', 2) === 0;
        $read = function (int $at, int $size) use ($tiff, $isLittle): int {
            if($at < 0 || $at + $size > strlen($tiff)) return 0;
            return unpack($size === 2 ? ($isLittle ? 'v' : 'n') : ($isLittle ? 'V' : 'N'), $tiff, $at)[1];
        };
        $list = $read(4, 4);
        for ($i = 0, $count = $read($list, 2); $i < $count; $i++) {
            $entry = $list + 2 + $i * 12;
            if($read($entry, 2) !== 0x0112) continue;
            $turn = $read($entry + 8, 2);
            return $turn >= 1 && $turn <= 8 ? $turn : 1;
        }
        return 1;
    }

    private static function turnSegment(int $turn): string
    {
        return $turn === 1 ? '' : "\xFF\xE1\x00\x22Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00".chr($turn)."\x00\x00\x00\x00\x00\x00";
    }

    /** PNG: 그림·투명·색·움직임 조각만. 글(tEXt)·EXIF·시각은 버린다 */
    private static function cleanPng(string $bytes): ?string
    {
        $kept = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'cICP', 'sBIT', 'bKGD', 'pHYs', 'acTL', 'fcTL', 'fdAT'];
        $clean = substr($bytes, 0, 8);
        $seen = [];
        for ($at = 8, $end = strlen($bytes); $at + 12 <= $end;) {
            $length = unpack('N', $bytes, $at)[1];
            if($length > $end - $at - 12) return null;
            $name = substr($bytes, $at + 4, 4);
            if(unpack('N', $bytes, $at + 8 + $length)[1] !== crc32(substr($bytes, $at + 4, $length + 4))) return null;
            if(($name === 'IHDR') !== ($at === 8)) return null;
            if(in_array($name, $kept, true)) $clean .= substr($bytes, $at, $length + 12);
            $seen[$name] = true;
            if($name === 'IEND') return isset($seen['IDAT']) && $length === 0 ? $clean : null;
            $at += $length + 12;
        }
        return null;
    }

    /** GIF: 그림과 움직임(시간·되풀이)만. 메모·글·XMP 는 버린다 */
    private static function cleanGif(string $bytes): ?string
    {
        $end = strlen($bytes);
        if($end < 13) return null;
        $tableSize = function (int $flags): int { return $flags & 0x80 ? 3 << (($flags & 7) + 1) : 0; };
        $at = 13 + $tableSize(ord($bytes[10]));
        $clean = substr($bytes, 0, $at);
        $images = 0;
        while ($at + 1 < $end || ($at < $end && $bytes[$at] === ';')) {
            $start = $at;
            $isKept = true;
            if($bytes[$at] === ';') return $images ? $clean.';' : null;
            if($bytes[$at] === ',') {
                if($at + 11 > $end) return null;
                // 머리의 크기만 작게 적고 큰 장을 넣을 수 있다
                [, $left, $top, $width, $height] = unpack('v4', $bytes, $at + 1);
                if(max($left + $width, $top + $height) > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) return null;
                $images++;
                $at += 11 + $tableSize(ord($bytes[$at + 9]));
            }elseif($bytes[$at] === '!') {
                $isKept = $bytes[$at + 1] === "\xF9" || ($bytes[$at + 1] === "\xFF" && in_array(substr($bytes, $at + 3, 11), ['NETSCAPE2.0', 'ANIMEXTS1.0'], true));
                $at += 2;
            }else return null;
            // 길이가 적힌 덩어리가 0 까지 이어진다
            do {
                if($at >= $end) return null;
                $length = ord($bytes[$at]);
                $at += $length + 1;
            } while ($length > 0);
            if($isKept) $clean .= substr($bytes, $start, $at - $start);
        }
        return null;
    }

    /**
     * 설정에 적을 주소. 로컬은 도메인이 바뀌어도 열리게 / 로 시작하는 경로, S3 는 CDN 의 전체 주소다
     * @param object $storage libraries/Storage.php
     */
    public static function address($storage, string $key): string
    {
        return $storage->isS3() ? $storage->url($key) : '/'.$key;
    }

    /** address() 의 거꾸로: 편집기에서 올린 이미지의 주소면 저장소 키(Storage::read 에 준다), 아니면 null. 옮기기 전의 로컬 주소도 알아본다 */
    public static function findKey($storage, string $address): ?string
    {
        foreach (array_unique(['/'.self::DIR, self::address($storage, rtrim(self::DIR, '/')).'/']) as $base) {
            if(strpos($address, $base) !== 0) continue;
            $name = substr($address, strlen($base));
            if(preg_match('~^\d{4}/[0-9a-f]{32}\.(?:'.implode('|', array_keys(self::TYPES)).')$~D', $name)) return self::DIR.$name;
        }
        return null;
    }

    /** 설정 JSON 의 올린 이미지 주소를 page_apply 가 복사한 뒤의 주소로 바꾼 글. 초안과 파일이 같은 내용인지 견줄 때만 쓴다 */
    public static function toPageAddresses($storage, string $json): string
    {
        $bases = '(?:https?://[^/"\s]+)?/'.preg_quote(self::DIR, '~').'|'.preg_quote(self::address($storage, rtrim(self::DIR, '/')).'/', '~');
        // 이름이 겹쳐 뒤에 해시를 붙인 복사본도 같은 이미지다
        $bases = "(?:{$bases})\d{4}/([0-9a-f]{32})|/".preg_quote(self::PAGE_DIR, '~').'([0-9a-f]{32})-[0-9a-f]{16}';
        return preg_replace('~(?:'.$bases.')(\.(?:'.implode('|', array_keys(self::TYPES)).'))~', '/'.self::PAGE_DIR.'$1$2$3', $json);
    }
}
