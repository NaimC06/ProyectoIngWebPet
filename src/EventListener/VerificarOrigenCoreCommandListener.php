<?php

namespace App\EventListener;

use App\Core\Demo\OrigenDemo;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: ConsoleEvents::COMMAND)]
final class VerificarOrigenCoreCommandListener
{
    public function __construct(private OrigenDemo $origen)
    {
    }

    public function __invoke(ConsoleCommandEvent $event): void
    {
        $this->origen->verificar();
    }
}
