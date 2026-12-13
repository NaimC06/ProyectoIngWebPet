<?php

namespace App\EventListener;

use App\Core\Demo\OrigenDemo;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
final class VerificarOrigenCoreListener
{
    public function __construct(private OrigenDemo $origen)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->origen->verificar();
        }
    }
}
