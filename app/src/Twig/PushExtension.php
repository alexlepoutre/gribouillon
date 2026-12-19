<?php

namespace App\Twig;

use App\Push\ApnsSender;
use App\Push\FcmSender;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Plateformes pour lesquelles le serveur sait envoyer des notifications : les apps
 * ne demandent l'autorisation (et un jeton) que si l'envoi est réellement possible.
 */
final class PushExtension extends AbstractExtension
{
    public function __construct(private readonly ApnsSender $apns, private readonly FcmSender $fcm)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('push_platforms', $this->platforms(...))];
    }

    public function platforms(): string
    {
        return implode(' ', array_keys(array_filter([
            'ios' => $this->apns->isConfigured(),
            'android' => $this->fcm->isConfigured(),
        ])));
    }
}
