<?php

namespace App\Controller;

use App\Repository\EtudiantRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\SalleRepository;
use App\Service\EmploiDuTempsService;
use App\Service\SalleDisponibiliteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard')]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(): Response
    {
        return $this->render('dashboard/admin.html.twig');
    }

    #[Route(
        '/admin/test-disponibilite',
        name: 'app_test_disponibilite',
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function testDisponibilite(
        SalleRepository $salleRepository,
        SalleDisponibiliteService $disponibiliteService
    ): Response {
        $salle = $salleRepository->findOneBy([
            'numero' => 'B101',
        ]);

        if ($salle === null) {
            throw $this->createNotFoundException(
                'Salle B101 introuvable.'
            );
        }

        $date = new \DateTimeImmutable('2026-11-16');
        $debut = new \DateTimeImmutable('08:30');
        $fin = new \DateTimeImmutable('10:00');

        $disponible = $disponibiliteService->estDisponible(
            $salle,
            $date,
            $debut,
            $fin
        );

        return new Response(
            $disponible
                ? 'Salle B101 : LIBRE'
                : 'Salle B101 : OCCUPÉE'
        );
    }

    #[Route('/student', name: 'app_student_dashboard')]
    #[IsGranted('ROLE_STUDENT')]
    public function student(
        Request $request,
        EtudiantRepository $etudiantRepository,
        EmploiDuTempsService $emploiDuTemps
    ): Response {
        // Uniquement le profil lié au compte connecté.
        $etudiant = $etudiantRepository->findOneBy(['user' => $this->getUser()]);
        $lundi = $emploiDuTemps->lundi($request->query->getString('week'));

        return $this->render('dashboard/student.html.twig', [
            'etudiant' => $etudiant,
            'lundi' => $lundi,
            'edt' => $etudiant?->getGroupe() !== null
                ? $emploiDuTemps->semaine($lundi, groupe: $etudiant->getGroupe())
                : null,
        ]);
    }

    #[Route('/professor', name: 'app_professor_dashboard')]
    #[IsGranted('ROLE_PROFESSOR')]
    public function professor(
        Request $request,
        ProfesseurRepository $professeurRepository,
        EmploiDuTempsService $emploiDuTemps
    ): Response {
        // Uniquement le profil lié au compte connecté.
        $professeur = $professeurRepository->findOneBy(['user' => $this->getUser()]);
        $lundi = $emploiDuTemps->lundi($request->query->getString('week'));

        return $this->render('dashboard/professor.html.twig', [
            'professeur' => $professeur,
            'lundi' => $lundi,
            'edt' => $professeur !== null
                ? $emploiDuTemps->semaine($lundi, professeur: $professeur)
                : null,
        ]);
    }
}
