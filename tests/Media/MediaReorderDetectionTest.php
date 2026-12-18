<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Tests\Media;

use MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer\MediaOrderListener;
use PHPUnit\Framework\TestCase;

class MediaReorderDetectionTest extends TestCase
{
    public function testDraggingCountsAsReordering(): void
    {
        $this->assertTrue(MediaOrderListener::isReordered(['a', 'b', 'c'], ['c', 'a', 'b']));
    }

    public function testAddingImagesIsNotReordering(): void
    {
        $this->assertFalse(MediaOrderListener::isReordered(['a', 'b'], ['a', 'b', 'x', 'y']));
    }

    public function testRemovingImagesIsNotReordering(): void
    {
        $this->assertFalse(MediaOrderListener::isReordered(['a', 'b', 'c'], ['a', 'c']));
    }

    public function testFirstSelectionIsNotReordering(): void
    {
        $this->assertFalse(MediaOrderListener::isReordered([], ['b', 'a']));
    }
}
