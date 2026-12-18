<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Zeigt „Vorschaubild (Video)“ in der Dateiverwaltung nur beim Bearbeiten von Videodateien.
 */
class VideoPosterFileListener
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    #[AsCallback(table: 'tl_files', target: 'config.onload')]
    public function addPosterField(DataContainer|null $dc = null): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $dc || 'edit' !== $request?->query->get('act') || !$dc->id) {
            return;
        }

        $extension = strtolower(pathinfo((string) $dc->id, PATHINFO_EXTENSION));

        if (\in_array($extension, TripPointFormListener::VIDEO_EXTENSIONS, true)) {
            $GLOBALS['TL_DCA']['tl_files']['palettes']['default'] .= ';tripPoster';
        }
    }
}
