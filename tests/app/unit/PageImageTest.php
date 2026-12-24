<?php
use PHPUnit\Framework\TestCase;

if (!defined('UPLOAD_MAX_FILESIZE')) define('UPLOAD_MAX_FILESIZE', 20 * 1024 * 1024);
require_once APPPATH.'libraries/Page_image.php';
require_once __DIR__.'/../support/ImageFiles.php';

/**
 * 편집기에서 올리는 이미지의 검사·정리·주소 (빌더-224, libraries/Page_image.php). 올리기 API 는 integration/PageImageApiTest
 */
class PageImageTest extends TestCase
{
    use ImageFiles;

    /** 그림의 점 하나하나 (움직이는 GIF 는 첫 장) */
    private static function pixels(string $bytes): string
    {
        $image = imagecreatefromstring($bytes);
        ob_start();
        imagegd2($image);
        return md5(ob_get_clean());
    }

    public function testKeepsThePictureAndDropsTheRest(): void
    {
        $files = ['jpg' => self::jpeg(6, 'SECRET-GPS'), 'png' => self::png('SECRET-GPS'), 'gif' => self::gif('SECRET-GPS')];
        foreach ($files as $extension => $bytes) {
            $this->assertStringContainsString('SECRET-GPS', $bytes);
            $read = Page_image::read($bytes.'<?php echo "TAIL";', $extension);
            $this->assertArrayNotHasKey('error', $read, $extension);
            $this->assertStringNotContainsString('SECRET-GPS', $read['bytes'], $extension);
            $this->assertStringNotContainsString('TAIL', $read['bytes'], $extension);
            $this->assertSame(self::pixels($bytes), self::pixels($read['bytes']), "$extension: 다시 압축하지 않는다");
            $this->assertSame($read['bytes'], Page_image::read($read['bytes'], $extension)['bytes'], "$extension: 다시 해도 같다");
        }
        // 움직임(두 장과 되풀이)은 남는다
        $gif = Page_image::read($files['gif'], 'gif')['bytes'];
        $this->assertSame([2, 1], [substr_count($gif, "!\xF9\x04"), substr_count($gif, 'NETSCAPE2.0')]);
    }

    /** 휴대폰 사진은 눕혀 저장하고 EXIF 로 방향을 알린다. 방향만 남기고 크기는 보이는 대로 준다 */
    public function testKeepsTheTurnOfPhotos(): void
    {
        foreach ([1 => [8, 5], 3 => [8, 5], 6 => [5, 8], 8 => [5, 8]] as $turn => $size) {
            foreach (['MM', 'II'] as $order) {
                $read = Page_image::read(self::jpeg($turn, 'x', $order), 'jpeg');
                $this->assertSame($size, [$read['width'], $read['height']], "$turn $order");
                $this->assertSame($turn === 1 ? 0 : 1, substr_count($read['bytes'], "Exif\0\0"), "$turn $order");
                // 정리한 파일에서 같은 방향을 다시 읽는다
                $this->assertSame($size, [Page_image::read($read['bytes'], 'jpg')['width'], Page_image::read($read['bytes'], 'jpg')['height']], "$turn $order");
            }
        }
        foreach ([0, 9, 300] as $wrong) $this->assertSame(8, Page_image::read(self::jpeg($wrong, 'x'), 'jpg')['width'], (string)$wrong);
    }

    public function testRefusesOtherContent(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="5"><script>alert(1)</script></svg>';
        foreach ([[$svg, 'svg'], [$svg, 'png'], ['<?php echo 1;', 'jpg'], ['', 'gif'], ['GIF89a', 'gif'], [self::png(), 'jpg'], [self::jpeg(), 'png'], [self::gif(), 'jpeg'], [self::png(), 'webp'], [self::png(), 'php'], ["BM".str_repeat("\0", 60), 'png']] as [$bytes, $extension]) {
            $this->assertSame(['error' => 'type'], Page_image::read($bytes, $extension), $extension.' '.substr($bytes, 0, 20));
        }
    }

    public function testRefusesDamagedFiles(): void
    {
        foreach (['jpg' => self::jpeg(6), 'png' => self::png(), 'gif' => self::gif()] as $extension => $bytes) {
            // 어디서 끊겨도 오류 없이 거절한다
            for ($length = 0; $length < strlen($bytes); $length++) $this->assertArrayHasKey('error', Page_image::read(substr($bytes, 0, $length), $extension), "$extension $length");
        }
        $png = self::png();
        $png[45] = chr(ord($png[45]) ^ 1);
        $this->assertSame(['error' => 'broken'], Page_image::read($png, 'png'), '검사합이 틀림');
        $this->assertSame(['error' => 'broken'], Page_image::read(str_replace(self::chunk('IEND', ''), self::chunk('IEND', '<script>'), self::png()), 'png'), '끝 조각에 다른 내용');
        // 크기를 두 번 적은 JPEG: 검사는 앞의 것, 브라우저는 뒤의 것을 볼 수 있다
        $jpeg = self::jpeg();
        $frame = substr($jpeg, strpos($jpeg, "\xFF\xC0"), 19);
        $this->assertSame(['error' => 'broken'], Page_image::read(str_replace($frame, $frame.str_replace("\x00\x05\x00\x08", "\xFF\xFF\xFF\xFF", $frame), $jpeg), 'jpg'));
    }

    /** 작은 파일도 풀면 클 수 있다. 머리에 적힌 크기만 보고 거절한다 */
    public function testRefusesTooManyPixels(): void
    {
        $sized = function (int $width, int $height): string {
            $head = pack('NN', $width, $height)."\x08\x02\x00\x00\x00";
            return "\x89PNG\r\n\x1a\n".self::chunk('IHDR', $head).self::chunk('IDAT', gzcompress('x')).self::chunk('IEND', '');
        };
        $this->assertSame(['error' => 'pixels'], Page_image::read($sized(10001, 1), 'png'));
        $this->assertSame(['error' => 'pixels'], Page_image::read($sized(1, 10001), 'png'));
        $this->assertSame(['error' => 'pixels'], Page_image::read($sized(8000, 7000), 'png'));
        $this->assertSame(8064, Page_image::read($sized(8064, 6048), 'png')['width'], '48MP 사진');
        // 머리의 크기는 작고 한 장만 큰 GIF
        foreach ([[0, 0, 10001, 1], [9999, 0, 8, 5], [0, 0, 8000, 7000]] as $frame) {
            $gif = preg_replace('/,\x00{4}\x08\x00\x05\x00/', ','.pack('v4', ...$frame), self::gif(), 1, $count);
            $this->assertSame([1, ['error' => 'broken']], [$count, Page_image::read($gif, 'gif')], implode(',', $frame));
        }
    }

    public function testLimitsFollowTheUploadConfig(): void
    {
        $this->assertSame(['gif', 'jpg', 'jpeg', 'png'], Page_image::extensions(['allowed_types' => 'gif|jpg|jpeg|png|webp|svg|pdf']));
        $this->assertSame(['png'], Page_image::extensions(['allowed_types' => 'PNG']));
        $this->assertSame([], Page_image::extensions(['allowed_types' => '*']));
        $this->assertSame([5120 * 1024, UPLOAD_MAX_FILESIZE, UPLOAD_MAX_FILESIZE], [Page_image::maxBytes(['max_size' => '5120']), Page_image::maxBytes(['max_size' => '999999']), Page_image::maxBytes([])]);
    }

    public function testAddressAndBack(): void
    {
        $storage = function (bool $isS3) {
            return new class($isS3) {
                private bool $isS3;
                public function __construct(bool $isS3) { $this->isS3 = $isS3; }
                public function isS3(): bool { return $this->isS3; }
                public function url($key): string { return 'https://cdn.example.com/'.substr($key, 7); }
            };
        };
        $file = '2026/'.str_repeat('0a', 16).'.png';
        $key = Page_image::DIR.$file;
        $this->assertSame("/public/uploads/pageImages/$file", Page_image::address($storage(false), $key));
        $this->assertSame("https://cdn.example.com/uploads/pageImages/$file", Page_image::address($storage(true), $key));
        foreach ([false, true] as $isS3) $this->assertSame($key, Page_image::findKey($storage($isS3), Page_image::address($storage($isS3), $key)));
        $this->assertSame($key, Page_image::findKey($storage(true), "/$key"), 'S3 로 옮기기 전에 적은 주소');
        foreach (["/public/uploads/articles/$file", '/public/uploads/pageImages/../../../.env', "/$key?x", "/$key\n", "https://evil.example/$key", "/public/uploads/pageImages/2026/a.png", '/public/assets/web/img/sample.svg', ''] as $other) {
            $this->assertNull(Page_image::findKey($storage(false), $other), $other);
        }
    }

    /** 적용할 때 복사한 이미지와 견주려고 주소를 맞춘다 (빌더-236) */
    public function testToPageAddresses(): void
    {
        $id = str_repeat('0a', 16);
        $page = "/public/assets/web/img/pages/{$id}.png";
        $local = new class { public function isS3(): bool { return false; } };
        $s3 = new class {
            public function isS3(): bool { return true; }
            public function url($key): string { return 'https://cdn.example.com/'.substr($key, 7); }
        };
        foreach ([
            [$local, "/public/uploads/pageImages/2026/{$id}.png"],
            [$local, "https://dev.example.com/public/uploads/pageImages/2026/{$id}.png"],
            [$local, "/public/assets/web/img/pages/{$id}-0123456789abcdef.png"],
            [$local, $page],
            [$s3, "https://cdn.example.com/uploads/pageImages/2026/{$id}.png"],
        ] as [$storage, $address]) $this->assertSame('{"html":"<img src=\\"'.$page.'\\">"}', Page_image::toPageAddresses($storage, '{"html":"<img src=\\"'.$address.'\\">"}'), $address);
        foreach (["/public/uploads/articles/2026/{$id}.png", "https://cdn.example.com/uploads/pageImages/2026/{$id}.png", '/public/assets/web/img/pages/b.png'] as $other) $this->assertSame($other, Page_image::toPageAddresses($local, $other));
    }
}
