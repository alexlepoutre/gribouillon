<?php

namespace App\Service;

use App\Entity\Note;
use App\Entity\User;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Qui est en train d'éditer une note, en ce moment.
 *
 * L'information est volatile et rafraîchie à chaque cycle de synchronisation :
 * elle vit dans le cache applicatif plutôt qu'en base, pour ne pas écrire à
 * chaque battement.
 */
class NotePresence
{
    /** Au-delà, la personne est considérée comme partie. */
    private const TIMEOUT_SECONDS = 12;

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    /**
     * Signale que $user regarde la note, à tel endroit, et renvoie les autres
     * personnes présentes avec la position de leur curseur.
     *
     * @param array $cursor position du curseur : `caret` pour une note texte,
     *                      `x`/`y` (coordonnées monde) pour un tableau blanc
     *
     * @return array<int, array{name: string, cursor: array}>
     */
    public function ping(Note $note, User $user, array $cursor = []): array
    {
        $item = $this->cache->getItem($this->key($note));
        $viewers = $item->isHit() && is_array($item->get()) ? $item->get() : [];

        $now = time();
        $viewers[(string) $user->getId()] = [
            'name' => (string) $user->getDisplayName(),
            'cursor' => $cursor,
            'ts' => $now,
        ];

        $viewers = array_filter(
            $viewers,
            static fn ($viewer) => is_array($viewer) && ($now - ($viewer['ts'] ?? 0)) < self::TIMEOUT_SECONDS
        );

        $item->set($viewers);
        $item->expiresAfter(self::TIMEOUT_SECONDS * 5);
        $this->cache->save($item);

        $current = (string) $user->getId();
        $others = [];
        foreach ($viewers as $id => $viewer) {
            if ((string) $id !== $current) {
                $others[] = [
                    'name' => $viewer['name'],
                    // Objet, même vide : le client lit \`cursor.caret\` sans se soucier du type.
                    'cursor' => (object) (is_array($viewer['cursor'] ?? null) ? $viewer['cursor'] : []),
                ];
            }
        }

        return $others;
    }

    /**
     * Identifiants des utilisateurs qui ont la note ouverte en ce moment :
     * inutile de leur envoyer une notification, ils voient déjà le changement.
     *
     * @return int[]
     */
    public function viewerIds(Note $note): array
    {
        $item = $this->cache->getItem($this->key($note));
        $viewers = $item->isHit() && is_array($item->get()) ? $item->get() : [];
        $now = time();

        $ids = [];
        foreach ($viewers as $id => $viewer) {
            if (is_array($viewer) && ($now - ($viewer['ts'] ?? 0)) < self::TIMEOUT_SECONDS) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private function key(Note $note): string
    {
        return 'note_presence_' . $note->getId();
    }
}
