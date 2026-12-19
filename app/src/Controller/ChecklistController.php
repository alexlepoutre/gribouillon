<?php

namespace App\Controller;

use App\Entity\Checklist;
use App\Entity\ChecklistAccess;
use App\Entity\ChecklistItem;
use App\Push\PushMessage;
use App\Push\PushNotifier;
use App\Repository\ChecklistAccessRepository;
use App\Repository\ChecklistRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ChecklistController extends AbstractController
{
    // --- Gestion par le propriétaire (connecté) ---

    #[Route('/checklist/new', name: 'app_checklist_new', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('checklist_new', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $title = trim((string) $request->request->get('title'));
        if ($title === '' || mb_strlen($title) > 255) {
            $this->addFlash('error', 'Le titre de la checklist est requis (255 caractères max).');
            return $this->redirectToRoute('app_dashboard');
        }

        $checklist = new Checklist();
        $checklist->setTitle($title);
        $checklist->setOwner($this->getUser());

        $em->persist($checklist);
        $em->flush();

        $this->addFlash('success', 'Checklist créée. Partagez le lien pour que d\'autres puissent participer.');

        return $this->redirectToRoute('app_checklist_show', ['token' => $checklist->getShareToken()]);
    }

    #[Route('/checklist/{id}/delete', name: 'app_checklist_delete', methods: ['POST'])]
    public function delete(Checklist $checklist, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUser() || $checklist->getOwner() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('checklist_delete' . $checklist->getId(), $request->request->get('_token'))) {
            $em->remove($checklist);
            $em->flush();
            $this->addFlash('success', 'Checklist supprimée.');
        }

        return $this->redirectToRoute('app_dashboard');
    }

    // --- Accès public via le lien de partage (aucun compte requis) ---

    #[Route('/c/{token}', name: 'app_checklist_show', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['GET'])]
    public function show(string $token, ChecklistRepository $repository, ChecklistAccessRepository $accessRepository, EntityManagerInterface $em): Response
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        $user = $this->getUser();

        // Un utilisateur connecté (non propriétaire) qui ouvre la liste devient
        // collaborateur : elle apparaîtra dans son dashboard
        if ($user !== null && $checklist->getOwner() !== $user) {
            $access = $accessRepository->findOneBy(['checklist' => $checklist, 'user' => $user]);
            if ($access === null) {
                $access = new ChecklistAccess();
                $access->setChecklist($checklist);
                $access->setUser($user);
                $em->persist($access);
            }
            $access->setLastSeenAt(new \DateTimeImmutable());
            $em->flush();
        }

        return $this->render('checklist/show.html.twig', [
            'checklist' => $checklist,
            'canDelete' => $user !== null,
            'defaultName' => $user?->getDisplayName(),
        ]);
    }

    #[Route('/c/{token}/data', name: 'app_checklist_data', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['GET'])]
    public function data(string $token, ChecklistRepository $repository): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        return $this->json($this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/add', name: 'app_checklist_item_add', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function addItem(string $token, Request $request, ChecklistRepository $repository, EntityManagerInterface $em, ChecklistAccessRepository $accesses, PushNotifier $push): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        $data = json_decode($request->getContent(), true) ?? [];
        $label = trim((string) ($data['label'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));

        if ($error = $this->validateName($name)) {
            return $this->json(['status' => 'error', 'message' => $error], 400);
        }
        if ($label === '' || mb_strlen($label) > 255) {
            return $this->json(['status' => 'error', 'message' => 'L\'élément est requis (255 caractères max).'], 400);
        }

        // Un nouvel élément apparaît en haut de la liste
        $minPosition = 0;
        foreach ($checklist->getItems() as $existing) {
            $minPosition = min($minPosition, $existing->getPosition());
        }

        $item = new ChecklistItem();
        $item->setLabel($label);
        $item->setAddedBy($name);
        $item->setPosition($minPosition - 1);
        $checklist->addItem($item);
        $checklist->touch();

        $em->persist($item);
        $em->flush();

        $this->notifyParticipants($checklist, sprintf('%s a ajouté « %s »', $name, $label), $accesses, $push);

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/{id}/check', name: 'app_checklist_item_check', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function checkItem(string $token, int $id, Request $request, ChecklistRepository $repository, EntityManagerInterface $em, ChecklistAccessRepository $accesses, PushNotifier $push): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        if ($item->isDeleted()) {
            return $this->json(['status' => 'error', 'message' => 'Cet élément a été supprimé.'], 409);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $checked = (bool) ($data['checked'] ?? true);
        $name = trim((string) ($data['name'] ?? ''));

        if ($checked) {
            if ($error = $this->validateName($name)) {
                return $this->json(['status' => 'error', 'message' => $error], 400);
            }
            $item->check($name);
        } else {
            $item->uncheck();
        }

        $em->flush();

        if ($checked) {
            $this->notifyParticipants($checklist, sprintf('%s a coché « %s »', $name, $item->getLabel()), $accesses, $push);
        }

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/reorder', name: 'app_checklist_reorder', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function reorder(string $token, Request $request, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        $data = json_decode($request->getContent(), true) ?? [];
        $order = $data['order'] ?? null;

        if (!is_array($order) || $order === []) {
            return $this->json(['status' => 'error', 'message' => 'Ordre invalide.'], 400);
        }

        $positions = array_flip(array_map('intval', array_values($order)));
        foreach ($checklist->getItems() as $item) {
            if (isset($positions[$item->getId()])) {
                $item->setPosition($positions[$item->getId()] + 1);
            }
        }

        // Parents issus du glisser-déposer : { id: parentId|null }. Un parent n'est
        // accepté que s'il reste lui-même une tâche de premier niveau.
        $parents = $data['parents'] ?? null;
        if (is_array($parents)) {
            $byId = [];
            foreach ($checklist->getActiveItems() as $item) {
                $byId[$item->getId()] = $item;
            }
            foreach ($parents as $id => $parentId) {
                $item = $byId[(int) $id] ?? null;
                if ($item === null) {
                    continue;
                }
                if ($parentId === null) {
                    $item->setParent(null);
                    continue;
                }
                $parent = $byId[(int) $parentId] ?? null;
                $parentIsTop = $parent !== null && (array_key_exists((string) $parent->getId(), $parents)
                    ? $parents[(string) $parent->getId()] === null
                    : $parent->getEffectiveParent() === null);
                if ($parent !== null && $parent !== $item && $parentIsTop) {
                    $item->setParent($parent);
                }
            }
        }
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    // Décaler à droite : la tâche devient sous-tâche de la tâche de premier niveau
    // située au-dessus (si celle du dessus est une sous-tâche, on rejoint son parent).
    #[Route('/c/{token}/item/{id}/indent', name: 'app_checklist_item_indent', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function indentItem(string $token, int $id, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();
        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        if ($item->isDeleted() || $item->isChecked()) {
            return $this->json(['status' => 'error', 'message' => 'Seule une tâche à faire peut être décalée.'], 409);
        }
        if ($item->getEffectiveParent() !== null) {
            return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
        }

        $tops = $this->sortedTopLevel($checklist);
        $index = array_search($item, $tops, true);
        $parent = $index > 0 ? $tops[$index - 1] : null;
        if ($parent === null || $parent->isChecked()) {
            return $this->json(['status' => 'error', 'message' => 'Aucune tâche au-dessus sous laquelle la ranger.'], 409);
        }

        // Placée en dernière sous-tâche du parent ; ses propres sous-tâches la suivent
        $position = 0;
        foreach ($this->childrenOf($checklist, $parent) as $child) {
            $position = max($position, $child->getPosition());
        }
        $ownChildren = $this->childrenOf($checklist, $item);
        $item->setParent($parent);
        $item->setPosition(++$position);
        foreach ($ownChildren as $child) {
            $child->setParent($parent);
            $child->setPosition(++$position);
        }
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    // Décaler à gauche : la sous-tâche repasse au premier niveau juste sous son
    // parent ; les sous-tâches à faire qui la suivaient deviennent les siennes.
    #[Route('/c/{token}/item/{id}/outdent', name: 'app_checklist_item_outdent', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function outdentItem(string $token, int $id, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();
        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        if ($item->isDeleted()) {
            return $this->json(['status' => 'error', 'message' => 'Cet élément a été supprimé.'], 409);
        }
        $parent = $item->getEffectiveParent();
        if ($parent === null) {
            $item->setParent(null);
            $em->flush();
            return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
        }

        $after = false;
        foreach ($this->childrenOf($checklist, $parent) as $sibling) {
            if ($sibling === $item) {
                $after = true;
                continue;
            }
            if ($after && !$sibling->isChecked()) {
                $sibling->setParent($item);
            }
        }
        $item->setParent(null);

        // Renumérote le premier niveau à faire en insérant la tâche après son parent
        $tops = array_values(array_filter(
            $this->sortedTopLevel($checklist),
            static fn (ChecklistItem $i) => $i !== $item && !$i->isChecked()
        ));
        $insertAt = array_search($parent, $tops, true);
        array_splice($tops, $insertAt === false ? count($tops) : $insertAt + 1, 0, [$item]);
        foreach ($tops as $i => $top) {
            $top->setPosition($i + 1);
        }
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/{id}/assign', name: 'app_checklist_item_assign', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function assignItem(string $token, int $id, Request $request, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        if ($item->isDeleted()) {
            return $this->json(['status' => 'error', 'message' => 'Cet élément a été supprimé.'], 409);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $assignedTo = trim((string) ($data['assignedTo'] ?? ''));

        if (mb_strlen($assignedTo) > 100) {
            return $this->json(['status' => 'error', 'message' => 'Le nom est trop long (100 caractères max).'], 400);
        }

        // Chaîne vide = retirer l'affectation
        $item->setAssignedTo($assignedTo === '' ? null : $assignedTo);
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/{id}/edit', name: 'app_checklist_item_edit', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function editItem(string $token, int $id, Request $request, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        if (!$this->getUser()) {
            return $this->json(['status' => 'error', 'message' => 'Seule une personne connectée peut modifier un élément.'], 403);
        }

        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        if ($item->isDeleted()) {
            return $this->json(['status' => 'error', 'message' => 'Cet élément a été supprimé.'], 409);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $label = trim((string) ($data['label'] ?? ''));

        if ($label === '' || mb_strlen($label) > 255) {
            return $this->json(['status' => 'error', 'message' => 'L\'élément est requis (255 caractères max).'], 400);
        }

        $item->setLabel($label);
        $checklist->touch();
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/{id}/delete',name: 'app_checklist_item_delete', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function deleteItem(string $token, int $id, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        // Réservé aux utilisateurs connectés (leur nom est tracé comme suppresseur)
        if (!$this->getUser()) {
            return $this->json(['status' => 'error', 'message' => 'Seule une personne connectée peut supprimer un élément.'], 403);
        }

        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        // Suppression douce : l'élément reste consultable dans « éléments supprimés »
        $item->setDeletedAt(new \DateTimeImmutable());
        $item->setDeletedBy($this->getUser()->getDisplayName());
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    #[Route('/c/{token}/item/{id}/restore', name: 'app_checklist_item_restore', requirements: ['token' => '[a-f0-9]{32,64}'], methods: ['POST'])]
    public function restoreItem(string $token, int $id, ChecklistRepository $repository, EntityManagerInterface $em): JsonResponse
    {
        $checklist = $repository->findOneBy(['shareToken' => $token])
            ?? throw $this->createNotFoundException();

        if (!$this->getUser()) {
            return $this->json(['status' => 'error', 'message' => 'Seule une personne connectée peut restaurer un élément.'], 403);
        }

        $item = $this->findItem($checklist, $id)
            ?? throw $this->createNotFoundException();

        $item->setDeletedAt(null);
        $item->setDeletedBy(null);
        $em->flush();

        return $this->json(['status' => 'ok'] + $this->serializeChecklist($checklist));
    }

    private function findItem(Checklist $checklist, int $id): ?ChecklistItem
    {
        foreach ($checklist->getItems() as $item) {
            if ($item->getId() === $id) {
                return $item;
            }
        }
        return null;
    }

    private static function compareItems(ChecklistItem $a, ChecklistItem $b): int
    {
        if ($a->isChecked() !== $b->isChecked()) {
            return $a->isChecked() <=> $b->isChecked();
        }
        if ($a->isChecked()) {
            return ($a->getCheckedAt() <=> $b->getCheckedAt()) ?: ($a->getId() <=> $b->getId());
        }
        return ($a->getPosition() <=> $b->getPosition()) ?: ($a->getId() <=> $b->getId());
    }

    /** @return ChecklistItem[] tâches actives de premier niveau, dans l'ordre affiché */
    private function sortedTopLevel(Checklist $checklist): array
    {
        $tops = array_values(array_filter(
            $checklist->getActiveItems()->toArray(),
            static fn (ChecklistItem $i) => $i->getEffectiveParent() === null
        ));
        usort($tops, [self::class, 'compareItems']);
        return $tops;
    }

    /** @return ChecklistItem[] sous-tâches actives d'une tâche, dans l'ordre affiché */
    private function childrenOf(Checklist $checklist, ChecklistItem $parent): array
    {
        $children = array_values(array_filter(
            $checklist->getActiveItems()->toArray(),
            static fn (ChecklistItem $i) => $i->getEffectiveParent() === $parent
        ));
        usort($children, [self::class, 'compareItems']);
        return $children;
    }

    /**
     * Prévient le propriétaire et les membres qui ont ouvert la checklist, sauf
     * l'auteur s'il est connecté — au plus une fois toutes les 5 minutes par checklist.
     */
    private function notifyParticipants(Checklist $checklist, string $body, ChecklistAccessRepository $accesses, PushNotifier $push): void
    {
        $recipients = [$checklist->getOwner()];
        foreach ($accesses->findBy(['checklist' => $checklist]) as $access) {
            $recipients[] = $access->getUser();
        }

        $actor = $this->getUser();
        $push->notify($recipients, new PushMessage(
            (string) $checklist->getTitle(),
            $body,
            '/c/'.$checklist->getShareToken(),
            'checklist-'.$checklist->getId(),
        ), $actor instanceof \App\Entity\User ? $actor : null, 300);
    }

    private function validateName(string $name): ?string
    {
        if ($name === '') {
            return 'Votre nom est requis.';
        }
        if (mb_strlen($name) > 100) {
            return 'Le nom est trop long (100 caractères max).';
        }
        return null;
    }

    private function serializeChecklist(Checklist $checklist): array
    {
        $tz = new \DateTimeZone('Europe/Paris');

        // Premier niveau : non cochés d'abord (ordre manuel), cochés à la fin ;
        // chaque tâche est suivie de ses sous-tâches, triées de la même façon.
        $items = [];
        foreach ($this->sortedTopLevel($checklist) as $top) {
            $items[] = $top;
            foreach ($this->childrenOf($checklist, $top) as $child) {
                $items[] = $child;
            }
        }

        $deleted = array_values(array_filter(
            $checklist->getItems()->toArray(),
            static fn (ChecklistItem $i) => $i->isDeleted()
        ));
        usort($deleted, static fn (ChecklistItem $a, ChecklistItem $b) =>
            ($b->getDeletedAt() <=> $a->getDeletedAt()) ?: ($b->getId() <=> $a->getId()));

        return [
            'title' => $checklist->getTitle(),
            'items' => array_map(static fn (ChecklistItem $item) => [
                'id' => $item->getId(),
                'parentId' => $item->getEffectiveParent()?->getId(),
                'label' => $item->getLabel(),
                'addedBy' => $item->getAddedBy(),
                'checked' => $item->isChecked(),
                'checkedBy' => $item->getCheckedBy(),
                'assignedTo' => $item->getAssignedTo(),
                'checkedAt' => $item->getCheckedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
                'createdAt' => $item->getCreatedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
            ], $items),
            'deletedItems' => array_map(static fn (ChecklistItem $item) => [
                'id' => $item->getId(),
                'label' => $item->getLabel(),
                'addedBy' => $item->getAddedBy(),
                'deletedAt' => $item->getDeletedAt()?->setTimezone($tz)->format('d/m/Y H:i'),
                'deletedBy' => $item->getDeletedBy(),
            ], $deleted),
        ];
    }
}
