<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Security\Voter;

use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDynamicPtableVoter;
use Doctrine\DBAL\Connection;
use MichaelGawlik\ReisetagebuchBundle\Security\TripPermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Inhaltselemente eines Reisepunkts darf bearbeiten, wer die Reise bearbeiten darf.
 *
 * @internal
 */
class TripContentVoter extends AbstractDynamicPtableVoter
{
    private array $trips = [];

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly Connection $connection,
    ) {
        parent::__construct($connection);
    }

    public function reset(): void
    {
        parent::reset();

        $this->trips = [];
    }

    protected function getTable(): string
    {
        return 'tl_content';
    }

    protected function hasAccessToRecord(TokenInterface $token, string $table, int $id): bool
    {
        if ('tl_trip_point' !== $table) {
            return true;
        }

        if (!$this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_ACCESS_MODULE])) {
            return false;
        }

        $this->trips[$id] ??= (int) $this->connection->fetchOne('SELECT pid FROM tl_trip_point WHERE id = ?', [$id]);

        return $this->trips[$id] && $this->accessDecisionManager->decide($token, [TripPermissions::USER_CAN_EDIT_TRIP], $this->trips[$id]);
    }
}
