<?php

namespace App\Controller;

use App\Entity\Note;
use App\Repository\ChecklistAccessRepository;
use App\Repository\ChecklistRepository;
use App\Repository\NoteRepository;
use App\Repository\NoteShareRepository;
use App\Service\NoteInvitationMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        return $this->render('home.html.twig');
    }

    #[Route('/dashboard', name: 'app_dashboard')]
    public function dashboard(
        NoteRepository $noteRepository,
        ChecklistRepository $checklistRepository,
        ChecklistAccessRepository $accessRepository,
        NoteShareRepository $noteShareRepository,
    ): Response
    {
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        $notes = $noteRepository->findBy(
            ['owner' => $this->getUser()],
            ['updatedAt' => 'DESC']
        );

        $checklists = $checklistRepository->findBy(
            ['owner' => $this->getUser()],
            ['updatedAt' => 'DESC']
        );

        $collaborations = array_map(
            static fn ($access) => $access->getChecklist(),
            $accessRepository->findBy(['user' => $this->getUser()], ['lastSeenAt' => 'DESC'])
        );

        $sharedNotes = array_map(
            static fn ($share) => $share->getNote(),
            $noteShareRepository->findAcceptedForUser($this->getUser())
        );

        return $this->render('dashboard/index.html.twig', [
            'notes' => $notes,
            'checklists' => $checklists,
            'collaborations' => $collaborations,
            'sharedNotes' => $sharedNotes,
        ]);
    }

    #[Route('/new/{type}', name: 'app_note_new', requirements: ['type' => 'text|canvas'])]
    public function newNote(string $type): Response
    {
        // Pas de création en base : tout vit côté client
        // On rend directement l'éditeur sans ID
        if ($type === 'canvas') {
            return $this->render('note/canvas.html.twig', [
                'note' => null,
                'isOwner' => true,
                'mailerEnabled' => false,
            ]);
        }

        return $this->render('note/text.html.twig', [
            'note' => null,
            'isOwner' => true,
            'mailerEnabled' => false,
        ]);
    }

    #[Route('/note/{id}', name: 'app_note_edit', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function editNote(Note $note, NoteInvitationMailer $mailer): Response
    {
        if (!$note->isEditableBy($this->getUser())) {
            // Page « accès refusé » incompréhensible pour qui arrive par une
            // invitation adressée à une autre adresse : on l'explique.
            $this->addFlash('error', sprintf(
                'Cette note n\'est pas partagée avec votre compte (%s). Demandez à son auteur·e de vous inviter à cette adresse.',
                $this->getUser()?->getUserIdentifier() ?? 'inconnu'
            ));

            return $this->redirectToRoute('app_dashboard');
        }

        $context = [
            'note' => $note,
            'isOwner' => $note->isOwnedBy($this->getUser()),
            'mailerEnabled' => $mailer->isEnabled(),
        ];

        if ($note->getType() === 'canvas') {
            return $this->render('note/canvas.html.twig', $context);
        }

        return $this->render('note/text.html.twig', $context);
    }

    #[Route('/note/{id}/preview', name: 'app_note_preview', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function notePreview(Note $note): Response
    {
        if (!$note->isEditableBy($this->getUser())) {
            throw $this->createAccessDeniedException();
        }

        $canvasData = $note->getCanvasData();

        return $this->json(['strokes' => $canvasData['strokes'] ?? []]);
    }

    #[Route('/note/save', name: 'app_note_save_new', methods: ['POST'])]
    public function saveNewNote(Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUser()) {
            return $this->json(['status' => 'auth_required'], 401);
        }

        $data = json_decode($request->getContent(), true);

        $note = new Note();
        $note->setTitle($data['title'] ?? 'Sans titre');
        $note->setType($data['type'] ?? 'text');
        $note->setOwner($this->getUser());

        if (isset($data['textContent'])) {
            $note->setTextContent($data['textContent']);
        }
        if (isset($data['canvasData'])) {
            $note->setCanvasData($data['canvasData']);
        }

        $em->persist($note);
        $em->flush();

        return $this->json(['status' => 'ok', 'id' => $note->getId()]);
    }

    #[Route('/note/{id}/save', name: 'app_note_save', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function saveNote(Note $note, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->getUser()) {
            return $this->json(['status' => 'auth_required'], 401);
        }

        if (!$note->isEditableBy($this->getUser())) {
            throw $this->createAccessDeniedException();
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['title'])) {
            $note->setTitle($data['title']);
        }
        if (isset($data['textContent'])) {
            $note->setTextContent($data['textContent']);
        }
        if (isset($data['canvasData'])) {
            $note->setCanvasData($data['canvasData']);
        }

        $note->bumpVersion();
        $em->flush();

        return $this->json(['status' => 'ok', 'id' => $note->getId(), 'version' => $note->getVersion()]);
    }

    #[Route('/note/{id}/delete', name: 'app_note_delete', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function deleteNote(Note $note, EntityManagerInterface $em, Request $request): Response
    {
        if (!$this->getUser() || $note->getOwner() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete' . $note->getId(), $request->request->get('_token'))) {
            $em->remove($note);
            $em->flush();
        }

        return $this->redirectToRoute('app_dashboard');
    }
}
