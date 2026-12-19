<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Controller\FrontendModule;

use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\ModuleModel;
use Contao\PageModel;
use Contao\StringUtil;
use MichaelGawlik\ReisetagebuchBundle\Frontend\TripPresenter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reiseliste mit Filtern (?land=, ?art=, ?mit=) – Template: frontend_module/trip_list
 */
#[AsFrontendModule('trip_list', category: 'travel_journal', template: 'frontend_module/trip_list')]
class TripListController extends AbstractFrontendModuleController
{
    public function __construct(private readonly TripPresenter $presenter)
    {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        $locale = $request->getLocale();
        $filter = array_filter([
            'land' => (string) $request->query->get('land', ''),
            'art' => (string) $request->query->get('art', ''),
            'mit' => (string) $request->query->get('mit', ''),
        ]);

        $reader = $model->jumpTo ? PageModel::findById($model->jumpTo) : $this->getPageModel();
        $trips = $this->presenter->trips($filter, StringUtil::deserialize($model->imgSize, true), $locale);

        foreach ($trips as &$trip) {
            $trip['href'] = $reader ? $this->generateContentUrl($reader, ['parameters' => '/'.$trip['alias']]) : null;
        }

        $template->set('trips', $trips);
        $template->set('filter', $filter);
        $template->set('filter_options', $this->presenter->filterOptions($locale));
        $template->set('base_url', strtok($request->getRequestUri(), '?'));
        $template->set('base_css', (bool) $model->tripBaseCss);
        // Versionsnummer gegen veraltete Dateien im Browser-Cache nach Updates
        $template->set('asset_version', (string) max(@filemtime(__DIR__.'/../../../public/frontend.css'), @filemtime(__DIR__.'/../../../public/frontend.js')));

        return $template->getResponse();
    }
}
