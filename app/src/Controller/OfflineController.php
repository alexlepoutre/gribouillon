<?php

namespace App\Controller;

use App\Entity\Checklist;
use App\Entity\Note;
use App\Entity\User;
use App\Repository\ChecklistAccessRepository;
use App\Repository\ChecklistRepository;
use App\Repository\NoteRepository;
use App\Repository\NoteShareRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Instantané des contenus récents, que les apps mobiles gardent sur le téléphone
 * pour les afficher sans réseau (mobile/www/offline.html).
 */
class OfflineController extends AbstractController
{
    use ChecklistSerialization;

    private const MAX_ITEMS = 40;
    /** Au-delà, le dessin n'est pas embarqué (stockage du téléphone, temps de transfert). */
    private const MAX_CANVAS_BYTES = 400_000;

    #[Route('/offline/snapshot', name: 'app_offline_snapshot', methods: ['GET'])]
    public function snapshot(
        NoteRepository $notes,
        NoteShareRepository $shares,
        ChecklistRepository $checklists,
        ChecklistAccessRepository $accesses,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['status' => 'auth_required'], 401);
        }

        $ownChecklists = $checklists->findBy(['owner' => $user], ['updatedAt' => 'DESC'], self::MAX_ITEMS);
        $joined = array_map(static fn ($a) => $a->getChecklist(), $accesses->findBy(['user' => $user], ['lastSeenAt' => 'DESC'], self::MAX_ITEMS));

        $ownNotes = $notes->findBy(['owner' => $user], ['updatedAt' => 'DESC'], self::MAX_ITEMS);
        $sharedNotes = array_map(static fn ($s) => $s->getNote(), $shares->findAcceptedForUser($user));

        $response = $this->json([
            'status' => 'ok',
            'user' => $user->getDisplayName(),
            'generatedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'checklists' => array_merge(
                array_map(fn (Checklist $c) => $this->checklistEntry($c, false), $ownChecklists),
                array_map(fn (Checklist $c) => $this->checklistEntry($c, true), array_filter($joined, static fn ($c) => $c !== null && $c->getOwner() !== $user)),
            ),
            'notes' => array_merge(
                array_map(fn (Note $n) => $this->noteEntry($n, false), $ownNotes),
                array_map(fn (Note $n) => $this->noteEntry($n, true), array_slice($sharedNotes, 0, self::MAX_ITEMS)),
            ),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function checklistEntry(Checklist $checklist, bool $shared): array
    {
        $data = $this->serializeChecklist($checklist);

        return [
            'token' => $checklist->getShareToken(),
            'title' => $data['title'],
            'shared' => $shared,
            'updatedAt' => $checklist->getUpdatedAt()?->format(\DATE_ATOM),
            'items' => array_map(static fn (array $i) => [
                'id' => $i['id'],
                'parentId' => $i['parentId'],
                'label' => $i['label'],
                'checked' => $i['checked'],
                'checkedBy' => $i['checkedBy'],
                'assignedTo' => $i['assignedTo'],
            ], $data['items']),
        ];
    }

    private function noteEntry(Note $note, bool $shared): array
    {
        $entry = [
            'id' => $note->getId(),
            'type' => $note->getType(),
            'title' => $note->getTitle(),
            'shared' => $shared,
            'updatedAt' => $note->getUpdatedAt()?->format(\DATE_ATOM),
        ];

        if ($note->getType() === 'canvas') {
            $entry['strokes'] = $this->compactStrokes($note->getCanvasData()['strokes'] ?? []);
        } else {
            $entry['text'] = (string) $note->getTextContent();
        }

        return $entry;
    }

    /**
     * Traits allégés : [couleur, largeur dans le dessin, gomme ?, [x, y, pression, …]].
     * `null` si le dessin est trop lourd pour être embarqué.
     */
    private function compactStrokes(array $strokes): ?array
    {
        $out = [];
        foreach ($strokes as $stroke) {
            if (!is_array($stroke) || !is_array($stroke['points'] ?? null) || count($stroke['points']) < 2) {
                continue;
            }
            $zoom = (float) ($stroke['zoom'] ?? 1) ?: 1.0;
            $flat = [];
            foreach ($stroke['points'] as $p) {
                $flat[] = round((float) ($p['x'] ?? 0), 1);
                $flat[] = round((float) ($p['y'] ?? 0), 1);
                $flat[] = round((float) ($p['pressure'] ?? 0.5), 2);
            }
            $out[] = [
                (string) ($stroke['color'] ?? '#1e293b'),
                round((float) ($stroke['size'] ?? 3) / $zoom, 3),
                ($stroke['tool'] ?? 'pen') === 'eraser' ? 1 : 0,
                $flat,
            ];
        }

        return strlen((string) json_encode($out)) > self::MAX_CANVAS_BYTES ? null : $out;
    }
}
