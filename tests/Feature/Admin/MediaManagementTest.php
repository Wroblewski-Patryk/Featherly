<?php

namespace Tests\Feature\Admin;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_media_index_uses_default_per_page_for_json_requests(): void
    {
        Media::unguarded(function () {
            for ($i = 0; $i < 45; $i++) {
                Media::create([
                    'path' => "media/test-{$i}.jpg",
                    'mime' => 'image/jpeg',
                    'size' => 1024 + $i,
                    'alt_text' => "image-{$i}",
                    'folder_id' => null,
                ]);
            }
        });

        $response = $this->actingAs($this->admin)->getJson(route('admin.media.index'));

        $response
            ->assertOk()
            ->assertJsonPath('media.per_page', 40)
            ->assertJsonPath('media.total', 45)
            ->assertJsonCount(40, 'media.data');
    }

    public function test_admin_media_index_caps_per_page_value(): void
    {
        Media::unguarded(function () {
            for ($i = 0; $i < 150; $i++) {
                Media::create([
                    'path' => "media/capped-{$i}.jpg",
                    'mime' => 'image/jpeg',
                    'size' => 2048 + $i,
                    'alt_text' => "cap-{$i}",
                    'folder_id' => null,
                ]);
            }
        });

        $response = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['per_page' => 999]));

        $response
            ->assertOk()
            ->assertJsonPath('media.per_page', 120)
            ->assertJsonPath('media.total', 150)
            ->assertJsonCount(120, 'media.data');
    }

    public function test_admin_media_index_supports_cursor_pagination_for_json_requests(): void
    {
        Media::unguarded(function () {
            for ($i = 0; $i < 6; $i++) {
                Media::create([
                    'path' => "media/cursor-{$i}.jpg",
                    'mime' => 'image/jpeg',
                    'size' => 3000 + $i,
                    'alt_text' => "cursor-{$i}",
                    'folder_id' => null,
                    'created_at' => now()->subSeconds($i),
                    'updated_at' => now()->subSeconds($i),
                ]);
            }
        });

        $firstPageResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', [
            'pagination' => 'cursor',
            'per_page' => 2,
            'sort' => 'created_at',
            'direction' => 'desc',
        ]));

        $firstPageResponse
            ->assertOk()
            ->assertJsonPath('media.per_page', 2)
            ->assertJsonCount(2, 'media.data');

        $nextCursor = $firstPageResponse->json('media.next_cursor');
        $this->assertNotNull($nextCursor);

        $secondPageResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', [
            'pagination' => 'cursor',
            'per_page' => 2,
            'sort' => 'created_at',
            'direction' => 'desc',
            'cursor' => $nextCursor,
        ]));

        $secondPageResponse
            ->assertOk()
            ->assertJsonPath('media.per_page', 2)
            ->assertJsonCount(2, 'media.data');

        $this->assertNotEquals(
            $firstPageResponse->json('media.data.0.id'),
            $secondPageResponse->json('media.data.0.id')
        );
    }

    public function test_upload_marks_duplicate_media_by_checksum_without_deleting_assets(): void
    {
        Storage::fake('public');

        $firstFile = UploadedFile::fake()->createWithContent('duplicate-1.jpg', 'same-binary-content');
        $secondFile = UploadedFile::fake()->createWithContent('duplicate-2.jpg', 'same-binary-content');

        $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [$firstFile],
        ])->assertRedirect();

        $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [$secondFile],
        ])->assertRedirect();

        $media = Media::orderBy('id')->get();

        $this->assertCount(2, $media);
        $this->assertNotNull($media[0]->checksum);
        $this->assertSame($media[0]->checksum, $media[1]->checksum);
        $this->assertSame($media[0]->id, $media[1]->duplicate_of_id);
    }

    #[DataProvider('maliciousSvgProvider')]
    public function test_upload_rejects_svg_payloads_before_persistence(
        string $filename,
        string $clientMimeType,
        string $content,
    ): void {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [$this->uploadedFile($filename, $content, $clientMimeType)],
        ]);

        $response->assertSessionHasErrors();
        $errors = $response->getSession()->get('errors');
        $this->assertTrue($errors->has('files') || $errors->has('files.0'));
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('media'));
    }

    public function test_mixed_upload_with_svg_is_rejected_atomically(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [
                $this->uploadedFile('safe.png', self::pngContent(), 'image/png'),
                $this->uploadedFile(
                    'disguised.jpg',
                    '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
                    'image/jpeg',
                ),
            ],
        ]);

        $response->assertSessionHasErrors('files');
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('media'));
    }

    public function test_svg_filename_is_rejected_even_when_content_is_a_supported_image(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [$this->uploadedFile('renamed.svg', self::pngContent(), 'image/png')],
        ]);

        $response->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('media'));
    }

    #[DataProvider('supportedUploadProvider')]
    public function test_supported_non_svg_uploads_retain_current_behavior(
        string $filename,
        string $clientMimeType,
        string $content,
        string $expectedMimeType,
    ): void {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)->post(route('admin.media.store'), [
            'files' => [$this->uploadedFile($filename, $content, $clientMimeType)],
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $media = Media::sole();

        $this->assertSame($expectedMimeType, $media->mime);
        $this->assertNotNull($media->checksum);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_admin_media_index_filters_by_file_type(): void
    {
        Media::unguarded(function () {
            Media::create([
                'path' => 'media/photo.jpg',
                'mime' => 'image/jpeg',
                'size' => 1200,
                'alt_text' => 'image',
                'folder_id' => null,
            ]);
            Media::create([
                'path' => 'media/song.mp3',
                'mime' => 'audio/mpeg',
                'size' => 1500,
                'alt_text' => 'audio',
                'folder_id' => null,
            ]);
            Media::create([
                'path' => 'media/video.mp4',
                'mime' => 'video/mp4',
                'size' => 1800,
                'alt_text' => 'video',
                'folder_id' => null,
            ]);
            Media::create([
                'path' => 'media/doc.pdf',
                'mime' => 'application/pdf',
                'size' => 2000,
                'alt_text' => 'document',
                'folder_id' => null,
            ]);
        });

        $imageResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['file_type' => 'image']));
        $audioResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['file_type' => 'audio']));
        $videoResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['file_type' => 'video']));
        $documentResponse = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['file_type' => 'document']));

        $imageResponse->assertOk()->assertJsonCount(1, 'media.data');
        $audioResponse->assertOk()->assertJsonCount(1, 'media.data');
        $videoResponse->assertOk()->assertJsonCount(1, 'media.data');
        $documentResponse->assertOk()->assertJsonCount(1, 'media.data');

        $this->assertSame('image/jpeg', $imageResponse->json('media.data.0.mime'));
        $this->assertSame('audio/mpeg', $audioResponse->json('media.data.0.mime'));
        $this->assertSame('video/mp4', $videoResponse->json('media.data.0.mime'));
        $this->assertSame('application/pdf', $documentResponse->json('media.data.0.mime'));
    }

    public function test_admin_media_index_defaults_invalid_file_type_to_all(): void
    {
        Media::unguarded(function () {
            Media::create([
                'path' => 'media/a.jpg',
                'mime' => 'image/jpeg',
                'size' => 1200,
                'alt_text' => 'image',
                'folder_id' => null,
            ]);
            Media::create([
                'path' => 'media/b.pdf',
                'mime' => 'application/pdf',
                'size' => 1500,
                'alt_text' => 'document',
                'folder_id' => null,
            ]);
        });

        $response = $this->actingAs($this->admin)->getJson(route('admin.media.index', ['file_type' => 'unsupported']));

        $response
            ->assertOk()
            ->assertJsonPath('filters.file_type', 'all')
            ->assertJsonCount(2, 'media.data');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function maliciousSvgProvider(): array
    {
        return [
            'script element' => [
                'script.svg',
                'image/svg+xml',
                '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            ],
            'event handler' => [
                'event.svg',
                'image/svg+xml',
                '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="1" height="1"/></svg>',
            ],
            'external reference' => [
                'external.svg',
                'image/svg+xml',
                '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://attacker.invalid/pixel"/></svg>',
            ],
            'javascript url' => [
                'javascript.svg',
                'image/svg+xml',
                '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><text>open</text></a></svg>',
            ],
            'foreign object' => [
                'foreign-object.svg',
                'image/svg+xml',
                '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><iframe srcdoc="<script>alert(1)</script>"/></foreignObject></svg>',
            ],
            'entity declaration' => [
                'entity.svg',
                'image/svg+xml',
                '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY payload SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&payload;</text></svg>',
            ],
            'utf16 encoding' => [
                'encoded.svg',
                'image/svg+xml',
                self::utf16LeSvgContent(),
            ],
            'svg bytes disguised as jpeg' => [
                'avatar.jpg',
                'image/jpeg',
                '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function supportedUploadProvider(): array
    {
        return [
            'jpeg' => ['photo.jpg', 'image/jpeg', self::jpegContent(), 'image/jpeg'],
            'png' => ['image.png', 'image/png', self::pngContent(), 'image/png'],
            'webp' => ['image.webp', 'image/webp', self::webpContent(), 'image/webp'],
            'gif' => ['animation.gif', 'image/gif', self::gifContent(), 'image/gif'],
            'pdf' => ['document.pdf', 'application/pdf', self::pdfContent(), 'application/pdf'],
            'mp4' => ['video.mp4', 'video/mp4', self::mp4Content(), 'video/mp4'],
            'zip' => ['archive.zip', 'application/zip', self::zipContent(), 'application/zip'],
        ];
    }

    private function uploadedFile(string $filename, string $content, string $clientMimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'featherly-media-');
        $this->assertNotFalse($path);
        $this->assertNotFalse(file_put_contents($path, $content));

        $this->beforeApplicationDestroyed(static function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });

        return new UploadedFile($path, $filename, $clientMimeType, UPLOAD_ERR_OK, true);
    }

    private static function jpegContent(): string
    {
        return hex2bin('ffd8ffe000104a46494600010100000100010000ffd9');
    }

    private static function pngContent(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true,
        );
    }

    private static function webpContent(): string
    {
        return base64_decode(
            'UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEAAUAmJaQAA3AA/v89WAAAAA==',
            true,
        );
    }

    private static function gifContent(): string
    {
        return base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true);
    }

    private static function pdfContent(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    }

    private static function mp4Content(): string
    {
        return hex2bin('00000018667479706d703432000000006d70343269736f6d');
    }

    private static function zipContent(): string
    {
        return "PK\x05\x06".str_repeat("\x00", 18);
    }

    private static function utf16LeSvgContent(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        return "\xFF\xFE".implode('', array_map(
            static fn (string $character): string => $character."\x00",
            str_split($svg),
        ));
    }
}
