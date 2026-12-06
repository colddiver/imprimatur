<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * A video on YouTube or Vimeo, from the address an author pastes. Nothing else can be embedded:
 * no other site, no embed code. The player loads from youtube-nocookie.com, or Vimeo with
 * "do not track", and only when the visitor asks for it (the theme's embed component).
 */
final class VideoUrl
{
    private function __construct(
        public readonly string $provider,
        public readonly string $id,
        private readonly ?string $hash = null,
    ) {
    }

    /**
     * youtube.com/watch?v=…, youtu.be/…, youtube.com/embed|shorts|live/…, youtube-nocookie.com/embed/…,
     * vimeo.com/<id> (with an unlisted video's hash: vimeo.com/<id>/<hash>), player.vimeo.com/video/<id>.
     */
    public static function parse(string $url): ?self
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower((string)preg_replace('/^(www\.|m\.)/', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $youtube = '[A-Za-z0-9_-]{11}';

        if ($host === 'youtube.com' && $path === '/watch' && is_string($query['v'] ?? null) && preg_match("/^$youtube$/", $query['v'])) {
            return new self('youtube', $query['v']);
        }
        $player = in_array($host, ['youtube.com', 'youtube-nocookie.com'], true);
        if ($player && preg_match("#^/(?:embed|shorts|live)/($youtube)/?$#", $path, $m)) {
            return new self('youtube', $m[1]);
        }
        if ($host === 'youtu.be' && preg_match("#^/($youtube)/?$#", $path, $m)) {
            return new self('youtube', $m[1]);
        }
        if ($host === 'vimeo.com' && preg_match('#^/(\d{1,12})(?:/([0-9a-f]{6,20}))?/?$#', $path, $m)) {
            return new self('vimeo', $m[1], $m[2] ?? null);
        }
        if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d{1,12})/?$#', $path, $m)) {
            $hash = is_string($query['h'] ?? null) && preg_match('/^[0-9a-f]{6,20}$/', $query['h']) ? $query['h'] : null;

            return new self('vimeo', $m[1], $hash);
        }

        return null;
    }

    /**
     * The player's address, started at once (the visitor has just asked for it).
     */
    public function embedUrl(): string
    {
        return $this->provider === 'youtube'
            ? 'https://www.youtube-nocookie.com/embed/' . $this->id . '?autoplay=1'
            : 'https://player.vimeo.com/video/' . $this->id . '?dnt=1&autoplay=1' . ($this->hash !== null ? '&h=' . $this->hash : '');
    }

    /**
     * The video's own page, for a visitor without JavaScript.
     */
    public function watchUrl(): string
    {
        return $this->provider === 'youtube'
            ? 'https://www.youtube.com/watch?v=' . $this->id
            : 'https://vimeo.com/' . $this->id . ($this->hash !== null ? '/' . $this->hash : '');
    }

    /**
     * @return array{provider: string, name: string, id: string, embedUrl: string, watchUrl: string}
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'name' => $this->provider === 'youtube' ? 'YouTube' : 'Vimeo',
            'id' => $this->id,
            'embedUrl' => $this->embedUrl(),
            'watchUrl' => $this->watchUrl(),
        ];
    }
}
