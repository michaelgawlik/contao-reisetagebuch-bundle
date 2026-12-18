<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Tests\Media;

use MichaelGawlik\ReisetagebuchBundle\Media\CaptureTimeReader;
use PHPUnit\Framework\TestCase;

class CaptureTimeReaderTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
    }

    public function testReadsCreationTimeFromMp4Version0(): void
    {
        $unix = gmmktime(5, 24, 0, 2, 8, 2019); // 08.02.2019 05:24 UTC
        $file = $this->video(pack('N', $unix + 2082844800), 0);

        $this->assertSame($unix, new CaptureTimeReader()->read($file));
    }

    public function testReadsCreationTimeFromMovVersion1WithMoovAtTheEnd(): void
    {
        $unix = gmmktime(22, 40, 0, 2, 9, 2019);
        $file = $this->video(pack('J', $unix + 2082844800), 1, 'mov', true);

        $this->assertSame($unix, new CaptureTimeReader()->read($file));
    }

    public function testZeroCreationTimeMeansUnknown(): void
    {
        $this->assertNull(new CaptureTimeReader()->read($this->video(pack('N', 0), 0)));
    }

    public function testBrokenOrForeignFilesGiveNull(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tlp').'.mp4';
        file_put_contents($file, 'kein Video');
        $this->files[] = $file;

        $this->assertNull(new CaptureTimeReader()->read($file));
        $this->assertNull(new CaptureTimeReader()->read('/gibt/es/nicht.jpg'));
    }

    /**
     * Minimale ISO-BMFF-Datei: ftyp + (mdat) + moov/mvhd.
     */
    private function video(string $creation, int $version, string $ext = 'mp4', bool $moovLast = false): string
    {
        $atom = static fn (string $type, string $body): string => pack('N', 8 + \strlen($body)).$type.$body;

        $mvhd = $atom('mvhd', \chr($version)."\0\0\0".$creation.str_repeat("\0", 1 === $version ? 8 : 4).str_repeat("\0", 80));
        $moov = $atom('moov', $mvhd);
        $ftyp = $atom('ftyp', 'isom'.pack('N', 0).'isom');
        $mdat = $atom('mdat', str_repeat("\x11", 64));

        $file = tempnam(sys_get_temp_dir(), 'tlp').'.'.$ext;
        file_put_contents($file, $moovLast ? $ftyp.$mdat.$moov : $ftyp.$moov.$mdat);
        $this->files[] = $file;

        return $file;
    }
}
