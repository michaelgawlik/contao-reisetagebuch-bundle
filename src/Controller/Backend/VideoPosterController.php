<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Controller\Backend;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\Dbafs;
use Contao\FilesModel;
use Contao\StringUtil;
use Contao\Validator;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Security\TripPermissions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Nimmt das im Backend aus einem Video erzeugte Vorschaubild entgegen und speichert es
 * neben dem Video. Der Verweis steht in tl_files.tripPoster des Videos – das Frontend nutzt ihn.
 *
 * Geschützt durch Contaos CSRF-Prüfung (REQUEST_TOKEN) und die Rechte am Reisepunkt.
 */
#[AsController]
#[Route('%contao.backend.route_prefix%/_reisetagebuch/video-poster', 'reisetagebuch_video_poster', defaults: ['_scope' => 'backend'], methods: ['POST'])]
class VideoPosterController extends AbstractController
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(TripPermissions::USER_CAN_ACCESS_MODULE);

        $pointId = $request->request->getInt('point');
        $videoUuid = (string) $request->request->get('video');
        $image = $request->files->get('poster');

        $point = $this->connection->fetchAssociative('SELECT * FROM tl_trip_point WHERE id = ?', [$pointId]);

        if (false === $point) {
            return new JsonResponse(['error' => 'Reisepunkt nicht gefunden'], 404);
        }

        $this->denyAccessUnlessGranted(ContaoCorePermissions::DC_PREFIX.'tl_trip_point', new UpdateAction('tl_trip_point', $point));

        if (!Validator::isUuid($videoUuid)) {
            return new JsonResponse(['error' => 'Ungültiges Video'], 400);
        }

        $binary = StringUtil::uuidToBin($videoUuid);

        // Das Video muss zur Galerie genau dieses Reisepunkts gehören
        if (!\in_array($binary, StringUtil::deserialize($point['media'], true), true)) {
            return new JsonResponse(['error' => 'Video gehört nicht zu diesem Reisepunkt'], 403);
        }

        if (null === $image || !$image->isValid() || $image->getSize() > self::MAX_BYTES) {
            return new JsonResponse(['error' => 'Kein gültiges Bild'], 400);
        }

        $size = @getimagesize($image->getPathname());

        if (false === $size || IMAGETYPE_JPEG !== $size[2]) {
            return new JsonResponse(['error' => 'Nur JPEG erlaubt'], 400);
        }

        $this->framework->initialize();
        $video = $this->framework->getAdapter(FilesModel::class)->findByUuid($binary);

        if (null === $video) {
            return new JsonResponse(['error' => 'Video nicht gefunden'], 404);
        }

        // Neben dem Video ablegen: <name>-vorschau.jpg (vorhandenes Bild wird ersetzt)
        $target = Path::getDirectory($video->path).'/'.Path::getFilenameWithoutExtension($video->path).'-vorschau.jpg';
        $image->move(Path::join($this->projectDir, Path::getDirectory($target)), basename($target));

        $poster = Dbafs::addResource($target);
        $this->connection->update('tl_files', ['tripPoster' => $poster->uuid], ['id' => $video->id]);

        return new JsonResponse(['poster' => $target, 'width' => $size[0], 'height' => $size[1]]);
    }
}
