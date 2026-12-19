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
 * Kopf für die Startseite: aktuelle Reise (unterwegs, mit letztem Punkt) oder die letzte Reise.
 * Template: frontend_module/trip_hero
 */
#[AsFrontendModule('trip_hero', category: 'travel_journal', template: 'frontend_module/trip_hero')]
class TripHeroController extends AbstractFrontendModuleController
{
    public function __construct(private readonly TripPresenter $presenter)
    {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        $trip = $this->presenter->heroTrip(StringUtil::deserialize($model->imgSize, true), $request->getLocale());

        if (null === $trip) {
            return new Response();
        }

        $reader = $model->jumpTo ? PageModel::findById($model->jumpTo) : null;
        $href = $reader ? $this->generateContentUrl($reader, ['parameters' => '/'.$trip['alias']]) : null;

        $template->set('trip', $trip);
        $template->set('trip_url', $href);
        // Unterwegs: direkt zum letzten Punkt springen
        $template->set('point_url', $href && $trip['travelling'] && $trip['lastPoint'] ? $href.'#'.$trip['lastPoint']['alias'] : $href);
        $template->set('base_css', (bool) $model->tripBaseCss);
        $template->set('asset_version', (string) max(@filemtime(__DIR__.'/../../../public/frontend.css'), @filemtime(__DIR__.'/../../../public/frontend.js')));

        return $template->getResponse();
    }
}
