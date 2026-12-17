<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use MichaelGawlik\ReisetagebuchBundle\Security\TripPermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Eine Nutzerin sieht und bearbeitet nur die Reisen, die ihr (oder ihrer Gruppe) freigegeben sind.
 *
 * @internal
 */
class TripAccessVoter extends AbstractDataContainerVoter
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function getTable(): string
    {
        return 'tl_trip';
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if (!$this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_ACCESS_MODULE])) {
            return false;
        }

        return match (true) {
            $action instanceof CreateAction => $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_CREATE_TRIPS]),
            $action instanceof ReadAction,
            $action instanceof UpdateAction => $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_EDIT_TRIP], (int) $action->getCurrentId()),
            $action instanceof DeleteAction => $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_EDIT_TRIP], (int) $action->getCurrentId())
                && $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_DELETE_TRIPS]),
        };
    }
}
