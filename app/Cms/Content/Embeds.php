<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Sdk\Hook;

/**
 * Embeds (2.18.0): a YouTube, Vimeo, Spotify… link on a line of its own becomes the player,
 * and [embed]URL[/embed] does the same anywhere. Nothing is fetched from the provider: each
 * provider turns the address into its embed address, so pages stay fast and private.
 *
 *   Hook::modify('embed:providers', function (array $providers) {
 *       $providers['example'] = [
 *           'pattern' => '#^https?://(www\.)?example\.com/v/(\w+)#i',
 *           'callback' => fn (array $m, string $url, array $atts) => Embeds::iframe('https://example.com/embed/'.$m[2], 'Example video'),
 *       ];
 *       return $providers;
 *   });
 *
 * Other hooks: embed:html ($html, $url, $provider, $atts), embed:enabled ($bool, $entry).
 */
class Embeds
{
    /** Entry content: links on their own line. Code examples are left alone. */
    public function content(string $html, $entry = null): string
    {
        if (! Hook::process('embed:enabled', true, $entry) || ! str_contains($html, 'http')) {
            return $html;
        }

        // Keep <pre>/<code> blocks untouched.
        $kept = [];
        $html = preg_replace_callback('#<(pre|code|textarea|script|style)\b[^>]*>.*?</\1>#is', function ($m) use (&$kept) {
            $kept[] = $m[0];

            return '%%CMS_EMBED_KEEP_'.(count($kept) - 1).'%%';
        }, $html) ?? $html;

        // <p>URL</p>, <p><a href="URL">URL</a></p>, or a bare URL on its own line.
        $html = preg_replace_callback(
            '#(^|\n|<p>|<p [^>]*>)\s*(?:<a\s[^>]*href="(https?://[^"\s<]+)"[^>]*>\s*https?://[^<\s]+\s*</a>|(https?://[^\s<"\']+))\s*(</p>|\r?\n|$)#i',
            function ($m) {
                $url = html_entity_decode($m[2] !== '' ? $m[2] : $m[3], ENT_QUOTES);
                $embed = $this->html($url);
                if ($embed === null) {
                    return $m[0];
                }
                $open = str_starts_with($m[1], '<p') ? '' : $m[1];
                $close = $m[4] === '</p>' ? '' : $m[4];

                return $open.$embed.$close;
            },
            $html
        ) ?? $html;

        foreach ($kept as $i => $block) {
            $html = str_replace('%%CMS_EMBED_KEEP_'.$i.'%%', $block, $html);
        }

        return $html;
    }

    /** [embed width="640" height="360" title="…"]https://…[/embed] */
    public function shortcode($atts, $content = ''): string
    {
        $atts = is_array($atts) ? $atts : [];
        if (str_contains((string) $content, 'cms-embed')) {
            return (string) $content; // already turned into a player (the link was on its own line)
        }
        $url = trim(html_entity_decode(strip_tags((string) ($content ?: ($atts['url'] ?? ''))), ENT_QUOTES));
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return '';
        }

        return $this->html($url, $atts)
            ?? '<p><a href="'.e($url).'" target="_blank" rel="noopener">'.e($url).'</a></p>';
    }

    /** The embed HTML for a URL, or null when no provider knows it. */
    public function html(string $url, array $atts = []): ?string
    {
        foreach ($this->providers() as $name => $provider) {
            if (! preg_match($provider['pattern'], $url, $m)) {
                continue;
            }
            $html = ($provider['callback'])($m, $url, $atts);
            if (! $html) {
                continue;
            }
            $html = '<figure class="cms-embed cms-embed--'.e($name).'"'.$this->sizeStyle($atts).'>'.$html.'</figure>';

            return (string) Hook::process('embed:html', $html, $url, $name, $atts);
        }

        return null;
    }

    public function providers(): array
    {
        $video = fn (string $src, string $title) => static::iframe($src, $title);

        $providers = [
            'youtube' => [
                'pattern' => '#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})(?:[^\s]*?[?&]t=(\d+))?#i',
                'callback' => fn ($m) => $video('https://www.youtube-nocookie.com/embed/'.$m[1].(! empty($m[2]) ? '?start='.(int) $m[2] : ''), 'YouTube video'),
            ],
            'vimeo' => [
                'pattern' => '#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/(\w+))?#i',
                'callback' => fn ($m) => $video('https://player.vimeo.com/video/'.$m[1].(! empty($m[2]) ? '?h='.$m[2] : ''), 'Vimeo video'),
            ],
            'dailymotion' => [
                'pattern' => '#^https?://(?:www\.)?(?:dailymotion\.com/video/|dai\.ly/)([a-z0-9]+)#i',
                'callback' => fn ($m) => $video('https://www.dailymotion.com/embed/video/'.$m[1], 'Dailymotion video'),
            ],
            'loom' => [
                'pattern' => '#^https?://(?:www\.)?loom\.com/(?:share|embed)/([a-f0-9]+)#i',
                'callback' => fn ($m) => $video('https://www.loom.com/embed/'.$m[1], 'Loom video'),
            ],
            'tiktok' => [
                'pattern' => '#^https?://(?:www\.)?tiktok\.com/@[\w.-]+/video/(\d+)#i',
                'callback' => fn ($m) => static::iframe('https://www.tiktok.com/embed/v2/'.$m[1], 'TikTok video', 'portrait'),
            ],
            'instagram' => [
                'pattern' => '#^https?://(?:www\.)?instagram\.com/(p|reel|tv)/([\w-]+)#i',
                'callback' => fn ($m) => static::iframe('https://www.instagram.com/'.$m[1].'/'.$m[2].'/embed', 'Instagram post', 'portrait'),
            ],
            'facebook' => [
                'pattern' => '#^https?://(?:www\.|m\.)?(?:facebook\.com|fb\.watch)/\S+#i',
                'callback' => function ($m, $url) {
                    $isVideo = (bool) preg_match('#/videos?/|/watch|fb\.watch|/reel/#i', $url);

                    return static::iframe('https://www.facebook.com/plugins/'.($isVideo ? 'video' : 'post').'.php?href='.rawurlencode($url).'&show_text=true', 'Facebook '.($isVideo ? 'video' : 'post'), $isVideo ? 'video' : 'post');
                },
            ],
            'x' => [
                'pattern' => '#^https?://(?:www\.|mobile\.)?(?:twitter|x)\.com/\w+/status/(\d+)#i',
                'callback' => fn ($m) => static::iframe('https://platform.twitter.com/embed/Tweet.html?id='.$m[1].'&dnt=true', 'Post on X', 'post'),
            ],
            'spotify' => [
                'pattern' => '#^https?://open\.spotify\.com/(?:intl-\w+/)?(track|album|playlist|episode|show|artist)/(\w+)#i',
                'callback' => fn ($m) => static::iframe('https://open.spotify.com/embed/'.$m[1].'/'.$m[2], 'Spotify', in_array($m[1], ['track', 'episode'], true) ? 'audio' : 'player'),
            ],
            'soundcloud' => [
                'pattern' => '#^https?://(?:www\.|m\.)?soundcloud\.com/[\w-]+/[\w-]+#i',
                'callback' => fn ($m, $url) => static::iframe('https://w.soundcloud.com/player/?url='.rawurlencode($url).'&visual=false', 'SoundCloud', 'audio-tall'),
            ],
            'google-maps' => [
                'pattern' => '#^https?://(?:www\.)?google\.[a-z.]+/maps/embed\?\S+#i',
                'callback' => fn ($m, $url) => static::iframe($url, 'Google Map', 'map'),
            ],
            'canva' => [
                'pattern' => '#^https?://(?:www\.)?canva\.com/design/([\w-]+)/([\w-]+)/view#i',
                'callback' => fn ($m) => static::iframe('https://www.canva.com/design/'.$m[1].'/'.$m[2].'/view?embed', 'Canva design'),
            ],
            'codepen' => [
                'pattern' => '#^https?://codepen\.io/([\w-]+)/pen/(\w+)#i',
                'callback' => fn ($m) => static::iframe('https://codepen.io/'.$m[1].'/embed/'.$m[2].'?default-tab=result', 'CodePen', 'map'),
            ],
        ];

        return (array) Hook::process('embed:providers', $providers);
    }

    /** A lazy, sandbox-friendly iframe. $shape: video (16:9), portrait, post, audio, audio-tall, player, map. */
    public static function iframe(string $src, string $title, string $shape = 'video'): string
    {
        return '<div class="cms-embed__frame cms-embed__frame--'.e($shape).'"><iframe src="'.e($src).'" title="'.e($title).'" loading="lazy"'
            .' allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen"'
            .' referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>';
    }

    protected function sizeStyle(array $atts): string
    {
        $width = (int) ($atts['width'] ?? 0);

        return $width > 0 ? ' style="max-width:'.$width.'px"' : '';
    }
}
