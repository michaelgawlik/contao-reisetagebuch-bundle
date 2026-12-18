<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Tests\Media;

use MichaelGawlik\ReisetagebuchBundle\Media\CaptureTimeReader;
use MichaelGawlik\ReisetagebuchBundle\Media\MediaOrder;
use PHPUnit\Framework\TestCase;

class MediaOrderTest extends TestCase
{
    public function testSortsByCaptureTime(): void
    {
        $order = MediaOrder::byCaptureTime([
            ['key' => 'c', 'name' => 'a.jpg', 'captured' => 300],
            ['key' => 'a', 'name' => 'z.jpg', 'captured' => 100],
            ['key' => 'b', 'name' => 'm.jpg', 'captured' => 200],
        ]);

        $this->assertSame(['a', 'b', 'c'], $order);
    }

    public function testImagesWithoutCaptureTimeGoLastByName(): void
    {
        $order = MediaOrder::byCaptureTime([
            ['key' => 'x10', 'name' => 'bild-10.jpg', 'captured' => null],
            ['key' => 'early', 'name' => 'zzz.jpg', 'captured' => 100],
            ['key' => 'x2', 'name' => 'bild-2.jpg', 'captured' => null],
        ]);

        $this->assertSame(['early', 'x2', 'x10'], $order);
    }

    public function testSameCaptureTimeFallsBackToNaturalName(): void
    {
        $order = MediaOrder::byCaptureTime([
            ['key' => 'b', 'name' => 'IMG (26).JPG', 'captured' => 500],
            ['key' => 'a', 'name' => 'IMG (25).JPG', 'captured' => 500],
        ]);

        $this->assertSame(['a', 'b'], $order);
    }

    public function testParsesExifDate(): void
    {
        $this->assertSame(
            (new \DateTimeImmutable('2019-02-23 07:04:12'))->getTimestamp(),
            CaptureTimeReader::parse('2019:02:23 07:04:12'),
        );
    }

    public function testIgnoresEmptyOrInvalidExifDates(): void
    {
        $this->assertNull(CaptureTimeReader::parse('0000:00:00 00:00:00'));
        $this->assertNull(CaptureTimeReader::parse(''));
        $this->assertNull(CaptureTimeReader::parse(null));
        $this->assertNull(CaptureTimeReader::parse('gestern'));
    }
}
