<?php
/** 시험에 쓰는 작은 이미지(8x5). $secret 은 촬영 정보나 메모에 넣는 글 */
trait ImageFiles
{
    private static function chunk(string $name, string $data): string
    {
        return pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));
    }

    private static function draw(string $kind): string
    {
        $image = imagecreatetruecolor(8, 5);
        imagefilledrectangle($image, 0, 0, 3, 4, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        ('image'.$kind)($image);
        return ob_get_clean();
    }

    protected static function jpeg(int $turn = 1, string $secret = 'secret', string $order = 'MM'): string
    {
        [$n, $N] = $order === 'MM' ? ['n', 'N'] : ['v', 'V'];
        // 목록의 앞에 다른 항목(만든 회사)을 두고 그 다음이 방향이다
        $exif = "Exif\0\0".$order.pack($n, 42).pack($N, 8).pack($n, 2)
            .pack($n, 0x010F).pack($n, 2).pack($N, strlen($secret)).pack($N, 38)
            .pack($n, 0x0112).pack($n, 3).pack($N, 1).pack($n, $turn).pack($n, 0).pack($N, 0).$secret;
        $segment = function (int $marker, string $body): string { return "\xFF".chr($marker).pack('n', strlen($body) + 2).$body; };
        return "\xFF\xD8".$segment(0xE1, $exif).$segment(0xFE, $secret).substr(self::draw('jpeg'), 2);
    }

    protected static function png(string $secret = 'secret'): string
    {
        $png = self::draw('png');
        // 8바이트 표지 + IHDR 25바이트 뒤
        return substr($png, 0, 33).self::chunk('tEXt', "Comment\0".$secret).self::chunk('eXIf', "MM\0*\0\0\0\x08\0\0\0\0\0\0".$secret).substr($png, 33);
    }

    protected static function gif(string $secret = 'secret'): string
    {
        $gif = self::draw('gif');
        $head = 13 + (3 << ((ord($gif[10]) & 7) + 1));
        $frame = substr($gif, $head, -1);
        $wait = "!\xF9\x04\x04\x0A\x00\x00\x00";
        return 'GIF89a'.substr($gif, 6, $head - 6)."!\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00"."!\xFE".chr(strlen($secret)).$secret."\0".$wait.$frame.$wait.$frame.';';
    }
}
