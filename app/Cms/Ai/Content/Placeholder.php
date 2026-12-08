<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Content;

/**
 * Original placeholder artwork (SVG) for pages, so the AI never hot-links or copies a reference site's photos.
 * The owner swaps them for real images in the Media library later.
 */
final class Placeholder
{
    public static function color(string $c, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $c) ? $c : $fallback;
    }

    public static function svg(int $w, int $h, string $label, string $bg = '#1f2937', string $fg = '#ffffff', string $style = 'photo', int $seed = 0): string
    {
        $w = max(16, min(3000, $w));
        $h = max(16, min(3000, $h));
        $bg = self::color($bg, '#1f2937');
        $fg = self::color($fg, '#ffffff');
        $label = htmlspecialchars(mb_substr($label, 0, 60), ENT_XML1 | ENT_QUOTES);
        mt_srand($seed ?: crc32($label.$w.$h));
        $font = max(12, (int) round(min($w, $h) / 12));

        $art = '';
        if ($style === 'pattern') {
            $step = max(20, (int) ($w / 14));
            for ($x = 0; $x < $w + $step; $x += $step) {
                for ($y = 0; $y < $h + $step; $y += $step) {
                    $r = mt_rand(2, (int) ($step / 3));
                    $art .= "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"{$r}\" fill=\"{$fg}\" opacity=\"0.08\"/>";
                }
            }
        } else { // soft "photo": layered hills and a sun
            $sunX = mt_rand((int) ($w * .55), (int) ($w * .85));
            $sunY = mt_rand((int) ($h * .15), (int) ($h * .35));
            $art .= "<circle cx=\"{$sunX}\" cy=\"{$sunY}\" r=\"".(int) (min($w, $h) * .09)."\" fill=\"{$fg}\" opacity=\"0.25\"/>";
            foreach ([0.55 => 0.10, 0.68 => 0.16, 0.8 => 0.24] as $base => $op) {
                $pts = "0,{$h} ";
                for ($i = 0; $i <= 6; $i++) {
                    $px = (int) ($w * $i / 6);
                    $py = (int) ($h * $base + mt_rand(-(int) ($h * .08), (int) ($h * .08)));
                    $pts .= "{$px},{$py} ";
                }
                $pts .= "{$w},{$h}";
                $art .= "<polygon points=\"{$pts}\" fill=\"{$fg}\" opacity=\"{$op}\"/>";
            }
        }
        $text = $label !== ''
            ? "<text x=\"50%\" y=\"50%\" dominant-baseline=\"middle\" text-anchor=\"middle\" font-family=\"system-ui,sans-serif\" font-size=\"{$font}\" fill=\"{$fg}\" opacity=\"0.85\">{$label}</text>"
            : '';

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\" role=\"img\" aria-label=\"{$label}\">"
            ."<defs><linearGradient id=\"g\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop offset=\"0\" stop-color=\"{$bg}\"/><stop offset=\"1\" stop-color=\"{$bg}\" stop-opacity=\"0.75\"/></linearGradient></defs>"
            ."<rect width=\"100%\" height=\"100%\" fill=\"url(#g)\"/>{$art}{$text}</svg>";
    }
}
