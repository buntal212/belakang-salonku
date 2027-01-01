<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CaptchaService
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const TTL_MINUTES = 5;

    /**
     * @return array{key: string, image: string, expires_in: int}
     */
    public function generate(int $length = 5): array
    {
        $alphabet = self::ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        $key = Str::uuid()->toString();
        Cache::put($this->cacheKey($key), hash('sha256', strtoupper($code)), now()->addMinutes(self::TTL_MINUTES));

        return [
            'key' => $key,
            'image' => 'data:image/svg+xml;base64,'.base64_encode($this->renderSvg($code)),
            'expires_in' => self::TTL_MINUTES * 60,
        ];
    }

    public function verify(?string $key, ?string $input): bool
    {
        if (! is_string($key) || trim($key) === '' || ! is_string($input) || trim($input) === '') {
            return false;
        }

        $storedHash = Cache::pull($this->cacheKey(trim($key)));
        if (! is_string($storedHash) || $storedHash === '') {
            return false;
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', $input));

        return hash_equals($storedHash, hash('sha256', $normalized));
    }

    private function cacheKey(string $key): string
    {
        return "salonku:captcha:{$key}";
    }

    private function renderSvg(string $code): string
    {
        $width = 164;
        $height = 48;
        $lines = '';
        $dots = '';
        $chars = '';

        for ($i = 0; $i < 4; $i++) {
            $x1 = random_int(0, 35);
            $y1 = random_int(6, $height - 6);
            $x2 = random_int($width - 35, $width);
            $y2 = random_int(6, $height - 6);
            $cx = random_int(45, $width - 45);
            $cy = random_int(2, $height - 2);
            $stroke = $i % 2 === 0 ? '#D9AE66' : '#C7B8A3';
            $lines .= "<path d=\"M{$x1} {$y1} Q {$cx} {$cy} {$x2} {$y2}\" fill=\"none\" stroke=\"{$stroke}\" stroke-width=\"1.25\" opacity=\"0.65\"/>";
        }

        for ($i = 0; $i < 22; $i++) {
            $cx = random_int(4, $width - 4);
            $cy = random_int(4, $height - 4);
            $r = random_int(1, 2);
            $dots .= "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"{$r}\" fill=\"#B89C76\" opacity=\"0.45\"/>";
        }

        $palette = ['#1F1A17', '#5C4020', '#3D2B1F', '#8A5F24', '#2C221C'];
        $len = strlen($code);
        $step = (int) floor(($width - 24) / max($len, 1));

        for ($i = 0; $i < $len; $i++) {
            $ch = htmlspecialchars($code[$i], ENT_XML1);
            $x = 16 + ($i * $step) + random_int(-2, 3);
            $y = 33 + random_int(-3, 3);
            $angle = random_int(-16, 16);
            $color = $palette[$i % count($palette)];
            $chars .= "<text x=\"{$x}\" y=\"{$y}\" fill=\"{$color}\" font-family=\"Georgia, 'Times New Roman', serif\" font-size=\"25\" font-weight=\"700\" transform=\"rotate({$angle} {$x} {$y})\">{$ch}</text>";
        }

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}">
  <rect width="100%" height="100%" rx="8" fill="#FAF6F0"/>
  {$dots}
  {$lines}
  {$chars}
</svg>
SVG;
    }
}
