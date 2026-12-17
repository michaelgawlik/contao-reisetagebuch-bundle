<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventSubscriber;

use MichaelGawlik\ReisetagebuchBundle\Trip\TripUpdater;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Schreibt am Ende jeder Anfrage die gesammelten Aktualisierungen der Reisen.
 */
class FlushTripUpdatesSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TripUpdater $tripUpdater)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onResponse', -64]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $this->tripUpdater->flush();
    }
}
