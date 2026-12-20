<?php

namespace App\Tests\Unit\Service\FileSystem;

use App\Exception\InvalidImageException;
use App\Service\FileSystem\FileAntiVirus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FileAntiVirusTest extends TestCase
{
    private const string EXIF_FIXTURE = __DIR__.'/../../../Application/Controller/Resource/test_test.jpg';

    private string $tempDir;

    private FileAntiVirus $antiVirus;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir().'/file_anti_virus_test_'.uniqid();
        mkdir($this->tempDir, 0777, true);
        $this->antiVirus = new FileAntiVirus();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tempDir.'/*') ?: []);
        rmdir($this->tempDir);
    }

    private function createImage(string $fileName, string $format, int $width = 8, int $height = 8, string $background = 'red'): string
    {
        $imagick = new \Imagick();
        $imagick->newImage($width, $height, new \ImagickPixel($background));
        $imagick->setImageFormat($format);
        $path = $this->tempDir.DIRECTORY_SEPARATOR.$fileName;
        $imagick->writeImage($format.':'.$path);
        $imagick->clear();

        return $path;
    }

    private function readBlob(string $content): \Imagick
    {
        $imagick = new \Imagick();
        $imagick->readImageBlob($content);

        return $imagick;
    }

    public function testJpegIsReEncodedAsJpg(): void
    {
        $result = $this->antiVirus->sanitize($this->createImage('photo.jpg', 'jpeg'));

        $this->assertSame('jpg', $result['extension']);
        $this->assertSame('JPEG', $this->readBlob($result['content'])->getImageFormat());
    }

    public function testPngIsReEncodedAsPngAndKeepsTransparency(): void
    {
        $result = $this->antiVirus->sanitize($this->createImage('logo.png', 'png', background: 'transparent'));

        $image = $this->readBlob($result['content']);
        $this->assertSame('png', $result['extension']);
        $this->assertSame('PNG', $image->getImageFormat());
        $this->assertTrue((bool) $image->getImageAlphaChannel());
        $this->assertSame(0.0, $image->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA));
    }

    public function testExtensionComesFromContentNotFromFileName(): void
    {
        $pngNamedJpg = $this->createImage('png.jpg', 'png');
        $jpegNamedPng = $this->createImage('jpeg.png', 'jpeg');

        $this->assertSame('png', $this->antiVirus->sanitize($pngNamedJpg)['extension']);
        $this->assertSame('jpg', $this->antiVirus->sanitize($jpegNamedPng)['extension']);
    }

    public function testExifMetadataIsRemovedFromJpeg(): void
    {
        $source = new \Imagick(self::EXIF_FIXTURE);
        $this->assertNotEmpty($source->getImageProperties('exif:*'));

        $result = $this->antiVirus->sanitize(self::EXIF_FIXTURE);

        $image = $this->readBlob($result['content']);
        $this->assertSame([], $image->getImageProperties('exif:*'));
        $this->assertSame([], $image->getImageProfiles('*', false));
        $this->assertStringNotContainsString('Exif', $result['content']);
    }

    public function testCommentsAndProfilesAreRemoved(): void
    {
        foreach (['jpeg' => 'meta.jpg', 'png' => 'meta.png'] as $format => $fileName) {
            $imagick = new \Imagick();
            $imagick->newImage(8, 8, new \ImagickPixel('blue'));
            $imagick->setImageFormat($format);
            $imagick->setImageProperty('comment', 'secret-location');
            $imagick->setImageProfile('xmp', '<x:xmpmeta xmlns:x="adobe:ns:meta/">secret-gps</x:xmpmeta>');
            $path = $this->tempDir.DIRECTORY_SEPARATOR.$fileName;
            $imagick->writeImage($format.':'.$path);
            $this->assertStringContainsString('secret-location', (string) file_get_contents($path));

            $result = $this->antiVirus->sanitize($path);

            $this->assertStringNotContainsString('secret-location', $result['content']);
            $this->assertStringNotContainsString('secret-gps', $result['content']);
            $this->assertSame([], $this->readBlob($result['content'])->getImageProfiles('*', false));
        }
    }

    public function testPngHasNoTextOrTimeChunks(): void
    {
        $result = $this->antiVirus->sanitize($this->createImage('chunks.png', 'png'));

        $this->assertStringNotContainsString('tEXt', $result['content']);
        $this->assertStringNotContainsString('tIME', $result['content']);
        $this->assertStringNotContainsString('date:', $result['content']);
    }

    public function testOrientationIsAppliedBeforeMetadataIsRemoved(): void
    {
        $imagick = new \Imagick(self::EXIF_FIXTURE);
        $imagick->cropImage(40, 20, 0, 0);
        $imagick->setImagePage(0, 0, 0, 0);
        $imagick->setImageOrientation(\Imagick::ORIENTATION_RIGHTTOP);
        $path = $this->tempDir.DIRECTORY_SEPARATOR.'rotated.jpg';
        $imagick->writeImage('jpeg:'.$path);
        $this->assertSame(\Imagick::ORIENTATION_RIGHTTOP, (new \Imagick($path))->getImageOrientation());

        $image = $this->readBlob($this->antiVirus->sanitize($path)['content']);

        $this->assertSame(20, $image->getImageWidth());
        $this->assertSame(40, $image->getImageHeight());
        $this->assertSame(\Imagick::ORIENTATION_UNDEFINED, $image->getImageOrientation());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFilesProvider(): array
    {
        return [
            'php code with jpg extension' => ['shell.jpg', '<?php system($_GET["c"]); ?>'],
            'php code with png extension' => ['shell.png', '<?php echo 1;'],
            'svg image' => ['image.png', '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8"/></svg>'],
            'html page' => ['page.jpg', '<html><script>alert(1)</script></html>'],
            'empty file' => ['empty.jpg', ''],
            'php after jpeg signature' => ['fake.jpg', "\xFF\xD8\xFF\xE0<?php echo 1; ?>"],
        ];
    }

    #[DataProvider('invalidFilesProvider')]
    public function testNonImageFilesAreRejected(string $fileName, string $content): void
    {
        $path = $this->tempDir.DIRECTORY_SEPARATOR.$fileName;
        file_put_contents($path, $content);

        $this->expectException(InvalidImageException::class);

        $this->antiVirus->sanitize($path);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unsupportedFormatsProvider(): array
    {
        return [
            'gif' => ['image.gif', 'gif'],
            'gif with jpg extension' => ['image.jpg', 'gif'],
            'bmp' => ['image.bmp', 'bmp'],
            'webp with png extension' => ['image.png', 'webp'],
        ];
    }

    #[DataProvider('unsupportedFormatsProvider')]
    public function testUnsupportedImageFormatsAreRejected(string $fileName, string $format): void
    {
        if (!\Imagick::queryFormats(strtoupper($format))) {
            $this->markTestSkipped(sprintf('Imagick cannot write %s.', $format));
        }

        $path = $this->createImage($fileName, $format);

        $this->expectException(InvalidImageException::class);

        $this->antiVirus->sanitize($path);
    }

    public function testMissingFileIsRejected(): void
    {
        $this->expectException(InvalidImageException::class);

        $this->antiVirus->sanitize($this->tempDir.DIRECTORY_SEPARATOR.'missing.jpg');
    }
}
