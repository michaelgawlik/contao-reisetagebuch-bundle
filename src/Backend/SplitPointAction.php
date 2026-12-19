<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Backend;

use Contao\BackendUser;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Trip\PointSplitter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * „Punkt aufteilen“ – Backend-Seite (key=split), wie Contaos key-Aktionen (z. B. Theme-Import).
 * Zeigt die Galerie mit Häkchen; die gewählten Medien werden ein neuer Reisepunkt.
 */
#[Autoconfigure(public: true)]
class SplitPointAction
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PointSplitter $splitter,
        private readonly Security $security,
        private readonly Studio $studio,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $router,
    ) {
    }

    public function run(): string
    {
        System::loadLanguageFile('tl_trip_point');
        $l = $GLOBALS['TL_LANG']['tl_trip_point'];

        $id = (int) Input::get('id');
        $point = $this->connection->fetchAssociative('SELECT * FROM tl_trip_point WHERE id = ?', [$id]);

        if (false === $point || !$this->security->isGranted(ContaoCorePermissions::DC_PREFIX.'tl_trip_point', new UpdateAction('tl_trip_point', $point))) {
            throw new AccessDeniedException('Reisepunkt nicht erlaubt');
        }

        $back = $this->router->generate('contao_backend', ['do' => 'trips', 'table' => 'tl_trip_point', 'id' => $point['pid']]);
        $media = StringUtil::deserialize($point['media'], true);

        if ('tl_trip_point_split' === Input::post('FORM_SUBMIT')) {
            $selected = array_map(StringUtil::uuidToBin(...), array_filter((array) Input::post('media'), 'is_string'));

            if ([] === $selected) {
                Message::addError($l['splitNone'][0] ?? 'Bitte mindestens ein Foto oder Video wählen.');
            } else {
                $user = $this->security->getUser();
                $newId = $this->splitter->split($id, $selected, $user instanceof BackendUser ? (int) $user->id : 0);
                Message::addConfirmation($l['splitDone'][0] ?? 'Neuer Reisepunkt angelegt.');

                throw new RedirectResponseException($this->router->generate('contao_backend', ['do' => 'trips', 'table' => 'tl_trip_point', 'act' => 'edit', 'id' => $newId]));
            }
        }

        $items = '';

        foreach ($media as $uuid) {
            $file = $this->connection->fetchAssociative('SELECT path, extension, tripPoster FROM tl_files WHERE uuid = ?', [$uuid]);

            if (false === $file) {
                continue;
            }

            $thumb = $file['tripPoster'] ?: (\in_array(strtolower((string) $file['extension']), ['mp4', 'm4v', 'mov', 'webm'], true) ? null : $uuid);
            $img = '▶';

            if (null !== $thumb) {
                try {
                    $src = $this->studio->createFigureBuilder()->fromUuid($thumb)->setSize([160, 120, 'crop'])->build()->getImage()->getImageSrc(true);
                    $img = '<img src="'.StringUtil::specialchars($src).'" alt="" width="160" height="120">';
                } catch (\Throwable) {
                }
            }

            $value = StringUtil::binToUuid($uuid);
            $items .= \sprintf(
                '<label class="trip-split-item"><input type="checkbox" name="media[]" value="%s"><span class="trip-split-thumb">%s</span><span class="trip-split-name">%s</span></label>',
                $value,
                $img,
                StringUtil::specialchars(basename((string) $file['path'])),
            );
        }

        return \sprintf(
            '<div id="tl_buttons"><a href="%s" class="header_back" accesskey="b">%s</a></div>%s
<form id="tl_trip_point_split" class="tl_form tl_edit_form" method="post">
<div class="tl_formbody_edit">
<input type="hidden" name="FORM_SUBMIT" value="tl_trip_point_split">
<input type="hidden" name="REQUEST_TOKEN" value="%s">
<fieldset class="tl_box"><legend>%s</legend>
<p class="tl_help tl_tip">%s</p>
<style>.trip-split{display:flex;flex-wrap:wrap;gap:.625rem;margin:.625rem 0}.trip-split-item{display:grid;gap:.25rem;width:10rem;cursor:pointer}.trip-split-thumb{display:grid;place-items:center;width:10rem;height:7.5rem;border-radius:.25rem;overflow:hidden;background:rgb(128 128 128/.2);outline:.1875rem solid transparent}.trip-split-item input{position:absolute;opacity:0}.trip-split-item input:checked+.trip-split-thumb{outline-color:#f47c00}.trip-split-name{font-size:.85em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}</style>
<div class="trip-split">%s</div>
</fieldset>
</div>
<div class="tl_formbody_submit"><div class="tl_submit_container"><button type="submit" class="tl_submit">%s</button></div></div>
</form>',
            StringUtil::specialchars($back),
            $GLOBALS['TL_LANG']['MSC']['backBT'] ?? 'Zurück',
            Message::generate(),
            StringUtil::specialchars(System::getContainer()->get('contao.csrf.token_manager')->getDefaultTokenValue()),
            StringUtil::specialchars(\sprintf($l['split'][0] ?? 'Punkt aufteilen', $point['title'])),
            StringUtil::specialchars($l['splitHelp'] ?? ''),
            $items,
            StringUtil::specialchars($l['splitSubmit'] ?? 'Als neuen Punkt abtrennen'),
        );
    }
}
