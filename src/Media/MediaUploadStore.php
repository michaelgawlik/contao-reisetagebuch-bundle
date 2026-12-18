<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Media;

use Contao\Automator;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Dbafs;
use Contao\Files;
use Contao\Folder;
use Contao\StringUtil;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

/**
 * Legt hochgeladene Fotos und Videos in den Ordner der Reise:
 * <uploadRoot>/<Alias der Reise>/<JJJJ-MM-TT des Punkts>/
 *
 * Contaos FileUpload lädt in einen temporären Ordner; hier werden die Dateien verschoben,
 * gleichnamige Dateien bekommen eine Nummer (Handyfotos heißen oft gleich) und alles wird
 * in der Dateiverwaltung (DBAFS) angemeldet.
 *
 * Der Upload-Ordner wird öffentlich geschaltet (wie das Häkchen „Öffentlich“ in der
 * Dateiverwaltung): Videos werden – wie beim Contao-Player – direkt ausgeliefert.
 */
class MediaUploadStore
{
    public const UPLOAD_ROOT = 'files/reisen';

    public function __construct(
        private readonly ContaoFramework $framework,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function targetFolder(string $tripAlias, int $date): string
    {
        $trip = '' !== $tripAlias ? $tripAlias : 'reise';

        return self::UPLOAD_ROOT.'/'.$trip.'/'.date('Y-m-d', $date ?: time());
    }

    /**
     * @param list<string> $uploadedPaths projektrelative Pfade aus Contaos FileUpload
     *
     * @return list<string> binäre UUIDs der abgelegten Dateien
     */
    public function store(array $uploadedPaths, string $targetFolder): array
    {
        $this->framework->initialize();

        if (!is_dir(Path::join($this->projectDir, $targetFolder))) {
            new Folder($targetFolder);
        }

        Dbafs::addResource($targetFolder);
        $this->ensurePublic();

        $files = Files::getInstance();
        $uuids = [];

        foreach ($uploadedPaths as $source) {
            if (!is_file(Path::join($this->projectDir, $source))) {
                continue;
            }

            $target = $this->uniquePath($targetFolder, basename($source));

            if (!$files->rename($source, $target)) {
                continue;
            }

            $model = Dbafs::addResource($target);

            if ($model?->uuid) {
                $uuids[] = $model->uuid;
            }
        }

        return $uuids;
    }

    private function uniquePath(string $folder, string $name): string
    {
        $info = pathinfo($name);
        $base = StringUtil::sanitizeFileName($info['filename'] ?? 'datei');
        $ext = isset($info['extension']) ? '.'.strtolower($info['extension']) : '';
        $candidate = $folder.'/'.$base.$ext;

        for ($i = 2; file_exists(Path::join($this->projectDir, $candidate)); ++$i) {
            $candidate = $folder.'/'.$base.'-'.$i.$ext;
        }

        return $candidate;
    }

    /**
     * Schaltet den Upload-Ordner öffentlich, genau wie Contaos Dateiverwaltung (tl_files, Feld „protected“).
     */
    private function ensurePublic(): void
    {
        $root = new Folder(self::UPLOAD_ROOT);

        if ($root->isUnprotected()) {
            return;
        }

        $root->unprotect();
        (new Automator())->generateSymlinks();
    }
}
