<?php
declare(strict_types=1);

namespace App\Test\TestCase\Markdown;

use App\Markdown\VideoUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VideoUrlTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function accepted(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'youtube', 'dQw4w9WgXcQ'],
            'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'youtube', 'dQw4w9WgXcQ'],
            'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
            'vimeo' => ['https://vimeo.com/76979871', 'vimeo', '76979871'],
            'vimeo player' => ['https://player.vimeo.com/video/76979871', 'vimeo', '76979871'],
        ];
    }

    #[DataProvider('accepted')]
    public function testAcceptsYouTubeAndVimeoAddresses(string $url, string $provider, string $id): void
    {
        $video = VideoUrl::parse($url);
        $this->assertNotNull($video);
        $this->assertSame($provider, $video->provider);
        $this->assertSame($id, $video->id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refused(): array
    {
        return [
            'other site' => ['https://video.example.com/watch?v=dQw4w9WgXcQ'],
            'look-alike host' => ['https://youtube.com.example.com/watch?v=dQw4w9WgXcQ'],
            'javascript' => ['javascript:alert(1)'],
            'no scheme' => ['youtube.com/watch?v=dQw4w9WgXcQ'],
            'bad id' => ['https://www.youtube.com/watch?v=short'],
            'id with quote' => ['https://youtu.be/dQw4w9WgX"Q'],
            'playlist' => ['https://www.youtube.com/playlist?list=PL123'],
            'vimeo channel' => ['https://vimeo.com/channels/staffpicks'],
            'embed code' => ['<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>'],
        ];
    }

    #[DataProvider('refused')]
    public function testRefusesEverythingElse(string $url): void
    {
        $this->assertNull(VideoUrl::parse($url));
    }

    public function testPlayersLoadWithoutTrackingCookies(): void
    {
        $youtube = VideoUrl::parse('https://youtu.be/dQw4w9WgXcQ');
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1', $youtube?->embedUrl());
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $youtube->watchUrl());

        // An unlisted Vimeo video keeps its hash.
        $vimeo = VideoUrl::parse('https://vimeo.com/76979871/abcdef1234');
        $this->assertSame('https://player.vimeo.com/video/76979871?dnt=1&autoplay=1&h=abcdef1234', $vimeo?->embedUrl());
        $this->assertSame('https://vimeo.com/76979871/abcdef1234', $vimeo->watchUrl());
    }
}
