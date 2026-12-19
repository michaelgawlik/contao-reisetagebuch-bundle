<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Controller\FrontendModule;

use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContextAccessor;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\Input;
use Contao\ModuleModel;
use Contao\PageModel;
use Contao\StringUtil;
use MichaelGawlik\ReisetagebuchBundle\Frontend\TripPresenter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reise „Mitreisen“: Karte, Route, Tagebuch – Template: frontend_module/trip_reader
 * Liest den Alias wie der Newsleser aus auto_item. ?mit=<alias> zeigt nur Punkte mit dieser Person.
 */
#[AsFrontendModule('trip_reader', category: 'travel_journal', template: 'frontend_module/trip_reader')]
class TripReaderController extends AbstractFrontendModuleController
{
    public function __construct(
        private readonly TripPresenter $presenter,
        private readonly ResponseContextAccessor $responseContextAccessor,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        // Über Input::get lesen, damit Contao den Parameter als benutzt markiert (sonst 404)
        $alias = Input::get('auto_item');

        if (null === $alias || '' === $alias) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $row = $this->presenter->findTrip((string) $alias);

        if (null === $row) {
            throw new PageNotFoundException('Reise nicht gefunden: '.$alias);
        }

        $page = $this->getPageModel();
        $overview = $model->jumpTo ? PageModel::findById($model->jumpTo) : null;
        $trip = $this->presenter->trip($row, StringUtil::deserialize($model->imgSize, true), $request->getLocale(), (string) $request->query->get('mit', ''));

        foreach (['prev', 'next'] as $k) {
            if ($trip['neighbours'][$k]) {
                $trip['neighbours'][$k]['href'] = $this->generateContentUrl($page, ['parameters' => '/'.$trip['neighbours'][$k]['alias']]);
            }
        }

        $template->set('trip', $trip);
        $template->set('trip_url', $this->generateContentUrl($page, ['parameters' => '/'.$trip['alias']]));
        $template->set('overview_url', $overview ? $this->generateContentUrl($overview) : null);
        $template->set('map_style', $model->tripMapStyle ?: 'https://tiles.openfreemap.org/styles/positron');
        $template->set('map_style_dark', $model->tripMapStyleDark ?: 'https://tiles.openfreemap.org/styles/dark');
        $template->set('map_relief', (bool) $model->tripRelief);
        // Fremde Server der Karte – die Karte lädt erst nach Zustimmung (Datenschutz)
        $mapHosts = array_values(array_unique(array_filter([
            parse_url($model->tripMapStyle ?: 'https://tiles.openfreemap.org/styles/positron', \PHP_URL_HOST),
            parse_url($model->tripMapStyleDark ?: 'https://tiles.openfreemap.org/styles/dark', \PHP_URL_HOST),
            $model->tripRelief ? 's3.amazonaws.com' : null,
        ])));
        $template->set('map_hosts', $mapHosts);
        $template->set('base_css', (bool) $model->tripBaseCss);
        $template->set('theme_switch', (bool) $model->tripThemeSwitch);
        // Versionsnummer gegen veraltete Dateien im Browser-Cache nach Updates
        $template->set('asset_version', (string) max(@filemtime(__DIR__.'/../../../public/frontend.css'), @filemtime(__DIR__.'/../../../public/frontend.js')));

        // Seitentitel und Beschreibung wie beim Newsleser
        $head = $this->responseContextAccessor->getResponseContext()?->get(HtmlHeadBag::class);
        $head?->setTitle($trip['title']);

        if ($trip['teaser']) {
            $head?->setMetaDescription($trip['teaser']);
        }

        return $template->getResponse();
    }
}
