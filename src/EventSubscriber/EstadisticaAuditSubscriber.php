<?php

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Registra accesos a rutas de estadística / riesgo en el canal monolog "audit".
 */
final class EstadisticaAuditSubscriber implements EventSubscriberInterface
{
    /** @var LoggerInterface */
    private $auditLogger;

    public function __construct(LoggerInterface $auditLogger)
    {
        $this->auditLogger = $auditLogger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => ['onKernelTerminate', -256],
        ];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        if (!$event->isMasterRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route', '');
        if ('' === $route || 0 !== strpos($route, 'estadistica_')) {
            return;
        }

        $this->auditLogger->info('Acceso estadística', [
            'route' => $route,
            'method' => $request->getMethod(),
            'uri' => $request->getRequestUri(),
            'ip' => $request->getClientIp(),
        ]);
    }
}
