<?php

namespace App\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SUPER_ADMIN')]
class AdminController extends AbstractController
{
    #[Route('/admin', name: 'app_admin')]
    public function index(UserRepository $userRepository): Response
    {
        $rows = $userRepository->findAllWithActivity();

        return $this->render('admin/index.html.twig', [
            'rows' => $rows,
            'totalNotes' => array_sum(array_map(fn ($r) => $r['canvasCount'] + $r['textCount'], $rows)),
            'totalChecklists' => array_sum(array_column($rows, 'checklistCount')),
        ]);
    }
}
