<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class ReleaseArchiveBuildTest extends TestCase
{
    public function test_tagged_archive_contains_built_assets_but_never_uses_local_state(): void
    {
        if (!class_exists(ZipArchive::class) || (new Process(['git', '--version']))->run() !== 0) {
            $this->markTestSkipped('Git and PHP ZipArchive are required.');
        }

        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'featherly-release-test-'.bin2hex(random_bytes(8));
        File::makeDirectory($root);
        try {
            $script = base_path('scripts/release/build-archive.php');
            $checkout = $root.DIRECTORY_SEPARATOR.'source';
            File::makeDirectory($checkout);
            $run = static function (array $command) use ($checkout): Process {
                $process = new Process($command, $checkout);
                $process->run();

                return $process;
            };
            $git = static function (array $args) use ($run): void {
                $process = $run(['git', '-c', 'user.name=Release Fixture', '-c', 'user.email=fixture@example.test',
                    '-c', 'commit.gpgsign=false', '-c', 'tag.gpgSign=false', ...$args]);
                self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
            };
            $files = [
                '.gitignore' => "/vendor/\n/public/build/\n/.env\n/storage/app/private/local.txt\n",
                '.gitattributes' => "CHANGELOG.md export-ignore\n",
                'VERSION' => "0.1.0-beta.1\n",
                'CHANGELOG.md' => "# Fixture changes\n",
                '.env.example' => "APP_NAME=Featherly\n",
                '.env' => "APP_NAME=LocalFixture\n",
                'artisan' => '',
                'composer.json' => '{}',
                'composer.lock' => '{}',
                'app/fixture.php' => '',
                'bootstrap/app.php' => '',
                'config/app.php' => '',
                'database/.gitignore' => '',
                'public/index.php' => '',
                'resources/fixture.php' => '',
                'routes/web.php' => '',
                'storage/app/private/.gitignore' => '',
                'storage/app/private/local.txt' => 'fixture',
                'vendor/autoload.php' => '',
                'public/build/manifest.json' => '{}',
            ];
            foreach ($files as $path => $content) {
                $target = $checkout.DIRECTORY_SEPARATOR.$path;
                File::ensureDirectoryExists(dirname($target));
                File::put($target, $content);
            }
            $git(['init', '--quiet']);
            $git(['add', '.']);
            $git(['commit', '--quiet', '-m', 'Release fixture']);
            $git(['tag', 'v0.1.0-beta.1']);

            $output = $root.DIRECTORY_SEPARATOR.'build';
            $failure = $run([PHP_BINARY, $script, 'v0.1.0-beta.2', $output]);
            $this->assertFalse($failure->isSuccessful());
            $this->assertDirectoryDoesNotExist($output);

            $result = $run([PHP_BINARY, $script, 'v0.1.0-beta.1', $output]);
            $this->assertTrue($result->isSuccessful(), $result->getErrorOutput());
            $manifest = json_decode(File::get($output.'/build-metadata.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('0.1.0-beta.1', $manifest['version']);
            $archive = $output.'/'.$manifest['archive'];
            $this->assertSame(hash_file('sha256', $archive), $manifest['sha256']);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($archive));
            $version = $zip->getFromName('VERSION');
            $this->assertIsString($version);
            $this->assertSame('0.1.0-beta.1', trim($version));
            $this->assertNotFalse($zip->locateName('vendor/autoload.php'));
            $this->assertNotFalse($zip->locateName('public/build/manifest.json'));
            $this->assertNotFalse($zip->locateName('CHANGELOG.md'));
            $this->assertFalse($zip->locateName('.env'));
            $this->assertFalse($zip->locateName('storage/app/private/local.txt'));
            $zip->close();

            File::put($checkout.'/VERSION', "0.1.0-beta.1\n\n");
            $dirty = $run([PHP_BINARY, $script, 'v0.1.0-beta.1', $root.'/dirty-build']);
            $this->assertFalse($dirty->isSuccessful());
            $this->assertStringContainsString('clean release checkout', $dirty->getErrorOutput());
        } finally {
            if (($resolved = realpath($root)) !== false && dirname($resolved) === realpath(sys_get_temp_dir())
                && str_starts_with(basename($resolved), 'featherly-release-test-')) {
                File::deleteDirectory($resolved);
            }
        }
    }
}
