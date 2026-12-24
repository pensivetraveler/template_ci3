<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_applier.php';
require_once __DIR__.'/Site_draft.php';

/**
 * 시각 빌더의 초안을 설정 파일에 적용할 JSON 으로 바꾼다 (빌더-236, docs/builder/resources.md 12장). module/cli page_apply 가 쓴다.
 * 편집기에서 올린 이미지는 git 에 없는 폴더에 있으므로, 배포하는 폴더(Page_image::PAGE_DIR)로 복사할 목록을 만들고 주소를 그쪽으로 바꾼다.
 * 파일은 쓰지 않는다. 내용의 검사와 쓰기는 Resource_applier 의 plan()·write() 다. 초안은 표에서 읽은 값도 믿지 않는다.
 */
class Page_applier
{
    /** @var array 새로 쓸 이미지. Resource_applier::write() 가 받는 모양 [파일 => ['before' => null, 'after' => 내용]] */
    public array $files = [];
    /** @var string[] [저장소 키 => 복사한 뒤의 주소] */
    public array $copies = [];
    /** @var string[] */
    public array $notes = [];

    private object $storage;
    private int $maxBytes;
    /** @var string[] 이 사이트의 주소 (http://… 까지) */
    private array $origins;
    /** 블록 정의와, 정의들이 이름으로 가리키는 모양(definitions) */
    private array $blocks;
    private array $shapes;
    /** @var string[] */
    private array $problems = [];

    /**
     * @param object $storage libraries/Storage.php
     * @param int $maxBytes 이미지 하나의 한도. 0 은 없음
     */
    public function __construct($storage, int $maxBytes, array $origins)
    {
        $this->storage = $storage;
        $this->maxBytes = $maxBytes;
        $this->origins = array_filter(array_map(function (string $url): string { return rtrim($url, '/'); }, $origins), 'strlen');
        $this->blocks = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs('web'));
        $this->shapes = array_merge([], ...array_values(array_column($this->blocks, 'definitions')));
    }

    /** 업로드 한도와 이 사이트의 주소를 설정에서 읽는다 */
    public static function fromConfig($storage, CI_Config $config): self
    {
        $upload = $config->item('page_image_upload_config') ?: $config->item('thumbnail_upload_config');
        return new self($storage, (int)($upload['max_size'] ?? 0) * 1024, [base_url(), get_site_url()]);
    }

    /**
     * 파일의 값이 이 초안을 적용한 것인지. 이미지 주소를 바꾸기 전의 값(resource_apply)이거나, 이미지가 모두 복사되어 있고 주소를 바꾼 값이다.
     * 비슷해 보이는 주소를 같다고 하면 저장할 때 해시가 바뀌어 남의 변경을 덮는다. 그래서 적용할 때와 같은 함수로 만든 값과 견준다
     * @param string $type screen | site
     */
    public function isApplied(string $type, array $draft, array $file): bool
    {
        if(Page_draft::isSame($draft, $file)) return true;
        try {
            $applied = $this->replaceImages([$type => $draft])[$type];
        } catch (RuntimeException $e) {
            return false;
        }
        return !count($this->files) && Page_draft::isSame($applied, $file);
    }

    /**
     * 초안 한 행 → resource_export 와 같은 모양의 글. 이름·해시·모양은 Resource_applier::readDoc() 이 본다
     * @param array $siteFile 사이트 공통 모양의 파일 값 (Site_draft::fromParts)
     */
    public static function toJson(object $row, array $siteFile): string
    {
        $place = ['platform' => $row->platform, 'class' => $row->class, 'method' => $row->method];
        // 초안은 사용자 페이지에만 있다
        if($row->platform !== Site_draft::PLACE['platform']) throw new RuntimeException('drafts can be applied only to web pages');
        $isSite = $place === Site_draft::PLACE;
        $value = $isSite ? Site_draft::decode($row->doc, $siteFile) : Page_draft::decode($row->doc);
        if($value === null) throw new RuntimeException('the draft cannot be read');
        $doc = ['format' => Resource_exporter::FORMAT] + ($isSite ? ['platform' => $row->platform] : $place) + ['base_hash' => $row->base_hash, $isSite ? 'site' : 'screen' => $value];
        return json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /** 올린 이미지의 주소를 바꾼 JSON. 복사할 것은 files·copies 에 모은다. 하나라도 읽을 수 없으면 예외 */
    public function replaceImages(array $doc): array
    {
        if(isset($doc['site'])) {
            foreach (SITE_BLOCKS as $name => $component) {
                if(is_array($doc['site']['nav'][$name] ?? null)) $doc['site']['nav'][$name] = $this->replaceInBlock($doc['site']['nav'][$name], $component);
            }
        }else{
            if(is_string($doc['screen']['seo']['image'] ?? null)) $doc['screen']['seo']['image'] = $this->replaceAddress($doc['screen']['seo']['image']);
            foreach ($doc['screen']['widgets'] ?? [] as $index => $widget) {
                if(!is_array($widget) || !is_string($widget['component'] ?? null) || !is_array($widget['settings'] ?? null)) continue;
                $doc['screen']['widgets'][$index]['settings'] = $this->replaceInBlock($widget['settings'], $widget['component']);
            }
        }
        if(count($this->problems)) throw new RuntimeException("cannot copy the images of this draft\n  ".implode("\n  ", array_unique($this->problems)));

        array_walk_recursive($doc, function ($value) {
            if(is_string($value) && preg_match('~public/uploads/[\w./%-]*~', $value, $match)) $this->notes[] = "{$match[0]}: not copied - public/uploads is not in git, so it will be missing after deployment";
        });
        $this->notes = array_values(array_unique($this->notes));
        return $doc;
    }

    private function replaceInBlock(array $settings, string $component): array
    {
        $block = $this->blocks[$component] ?? [];
        $props = array_merge($this->blocks[$block['extends'] ?? '']['props'] ?? [], $block['props'] ?? []);
        $settings = $this->replaceInValue($settings, ['props' => $props]);
        // 글로 받는 HTML 은 이 셋뿐이다 (Page_draft::clean, Site_draft::clean)
        if(in_array($component, ['block.text', 'block.footer'], true) && is_string($settings['html'] ?? null)) $settings['html'] = $this->replaceInHtml($settings['html']);
        return $settings;
    }

    /** 정의에서 url_ref 가 image 인 칸만. 목록과 묶음 안까지 */
    private function replaceInValue($value, array $schema)
    {
        if(is_string($value)) return ($schema['url_ref'] ?? '') === 'image' ? $this->replaceAddress($value) : $value;
        if(!is_array($value)) return $value;
        foreach ($value as $key => $item) {
            $inner = $schema['props'][$key] ?? $schema['items'] ?? $schema['values'] ?? [];
            if(is_array($inner) && is_string($inner['ref'] ?? null)) $inner += $this->shapes[$inner['ref']] ?? [];
            $value[$key] = $this->replaceInValue($item, is_string($inner) ? $this->shapes[$inner] ?? [] : $inner);
        }
        return $value;
    }

    /** 정화한 HTML 은 속성이 늘 큰따옴표 안에 있고 값의 < > " 는 바뀌어 있다. 바꿀 것이 없으면 받은 글 그대로 */
    private function replaceInHtml(string $html): string
    {
        $isChanged = false;
        $new = preg_replace_callback('~(<img(?:\s+[\w-]+="[^"]*")*?\s+src=")([^"]*)"~i', function (array $match) use (&$isChanged): string {
            $address = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $copied = $this->replaceAddress($address);
            if($copied === $address) return $match[0];
            $isChanged = true;
            return $match[1].htmlspecialchars($copied, ENT_QUOTES, 'UTF-8').'"';
        }, sanitize_rich_html($html));
        return $isChanged ? $new : $html;
    }

    private function replaceAddress(string $address): string
    {
        $key = $this->findKey($address);
        return $key === null ? $address : $this->copy($key);
    }

    /** 편집기에서 올린 이미지면 저장소 키. 사람이 전체 주소로 적은 것(seo.image)도 이 사이트의 것이면 알아본다 */
    private function findKey(string $address): ?string
    {
        $key = Page_image::findKey($this->storage, $address);
        if($key !== null || !preg_match('~^(https?://[^/?#]+)(/.*)$~Di', $address, $match)) return $key;
        $key = Page_image::findKey($this->storage, $match[2]);
        // 주소의 도메인은 서버마다 다르다. 다른 도메인이면 그 파일이 여기 있을 때만 이 사이트의 것으로 본다
        return $key !== null && (in_array($match[1], $this->origins, true) || $this->storage->exists($key)) ? $key : null;
    }

    /** 복사할 목록에 넣고 새 주소를 준다. 이름은 키의 파일 이름, 내용이 다른 파일이 그 이름을 쓰고 있으면 뒤에 내용의 해시를 붙인다 */
    private function copy(string $key): string
    {
        if(isset($this->copies[$key])) return $this->copies[$key];
        $bytes = $this->storage->read($key);
        if($bytes === null) return $this->refuse($key, 'cannot read this image here - the draft may be from another server. Put the file there, or upload it again in the editor');
        if($this->maxBytes > 0 && strlen($bytes) > $this->maxBytes) return $this->refuse($key, "larger than {$this->maxBytes} bytes");
        $extension = pathinfo($key, PATHINFO_EXTENSION);
        $image = Page_image::read($bytes, $extension);
        if(isset($image['error'])) return $this->refuse($key, "not an image that can be used ({$image['error']})");

        $name = pathinfo($key, PATHINFO_FILENAME);
        foreach ([$name, $name.'-'.substr(hash('sha256', $image['bytes']), 0, 16)] as $candidate) {
            $path = Page_image::PAGE_DIR."{$candidate}.{$extension}";
            $file = FCPATH.$path;
            $isTaken = file_exists($file) || is_link($file);
            if($isTaken && (is_link($file) || !is_file($file) || file_get_contents($file) !== $image['bytes'])) continue;
            if(!$isTaken) $this->files[$file] = ['before' => null, 'after' => $image['bytes']];
            return $this->copies[$key] = "/{$path}";
        }
        return $this->refuse($key, 'another file already has its name in '.Page_image::PAGE_DIR);
    }

    private function refuse(string $key, string $reason): string
    {
        $this->problems[] = "{$key}: {$reason}";
        return '';
    }
}
