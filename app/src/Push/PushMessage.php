<?php

namespace App\Push;

/**
 * Notification à afficher. `url` est le chemin ouvert dans l'app au toucher,
 * `thread` regroupe les notifications d'un même sujet (note, checklist).
 */
final class PushMessage
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly ?string $thread = null,
    ) {
    }
}
