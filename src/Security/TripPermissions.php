<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Security;

final class TripPermissions
{
    public const USER_CAN_ACCESS_MODULE = 'contao_user.modules.trips';

    public const USER_CAN_ACCESS_COMPANIONS = 'contao_user.modules.trip_companions';

    public const USER_CAN_EDIT_TRIP = 'contao_user.trips';

    public const USER_CAN_CREATE_TRIPS = 'contao_user.cud.tl_trip::create';

    public const USER_CAN_DELETE_TRIPS = 'contao_user.cud.tl_trip::delete';
}
