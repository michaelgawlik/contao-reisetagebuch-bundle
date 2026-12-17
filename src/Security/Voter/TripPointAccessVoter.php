<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use Contao\CoreBundle\Security\Voter\DataContainer\ParentAccessTrait;
use MichaelGawlik\ReisetagebuchBundle\Security\TripPermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * Reisepunkte darf bearbeiten, wer ihre Reise bearbeiten darf.
 *
 * @internal
 */
class TripPointAccessVoter extends AbstractDataContainerVoter
{
    use ParentAccessTrait;

    protected function getTable(): string
    {
        return 'tl_trip_point';
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        return $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_ACCESS_MODULE])
            && $this->hasAccessToParent($token, TripPermissions::USER_CAN_EDIT_TRIP, $action);
    }
}
