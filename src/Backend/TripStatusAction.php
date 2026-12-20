<?php

declare(strict_types=1);

namespace MichaelGawlik\ReisetagebuchBundle\Backend;

use Contao\Controller;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\Input;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Status einer Reise in der Liste weiterschalten (key=status): geplant → unterwegs → beendet → geplant.
 * Wie Contaos Umschalter (act=toggle): Link mit Request-Token, danach zurück zur Liste.
 */
#[Autoconfigure(public: true)]
class TripStatusAction
{
    public const CYCLE = ['planned' => 'travelling', 'travelling' => 'finished', 'finished' => 'planned'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $router,
        #[Autowire(service: 'contao.csrf.token_manager')] private readonly ContaoCsrfTokenManager $tokenManager,
        #[Autowire(param: 'contao.csrf_token_name')] private readonly string $tokenName,
    ) {
    }

    public function run(): string
    {
        if (!$this->tokenManager->isTokenValid(new CsrfToken($this->tokenName, (string) Input::get('rt')))) {
            throw new AccessDeniedException('Ungültiges Request-Token');
        }

        $id = (int) Input::get('id');
        $trip = $this->connection->fetchAssociative('SELECT * FROM tl_trip WHERE id = ?', [$id]);

        if (false === $trip || !$this->security->isGranted(ContaoCorePermissions::DC_PREFIX.'tl_trip', new UpdateAction('tl_trip', $trip))) {
            throw new AccessDeniedException('Reise nicht erlaubt');
        }

        $next = self::CYCLE[$trip['status']] ?? 'planned';
        $this->connection->update('tl_trip', ['status' => $next, 'tstamp' => time()], ['id' => $id]);

        Controller::redirect($this->router->generate('contao_backend', ['do' => 'trips']));

        return '';
    }

    /**
     * Link mit Token für die Operation in der Liste.
     */
    public function url(int $id): string
    {
        return $this->router->generate('contao_backend', ['do' => 'trips', 'key' => 'status', 'id' => $id, 'rt' => $this->tokenManager->getDefaultTokenValue()]);
    }
}
