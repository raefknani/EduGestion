<?php

namespace App\Controller;

use App\Repository\AbsenceRepository;
use App\Repository\EtudiantRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Absences de l'étudiant connecté — consultation uniquement
 * (aucune route de création/modification côté étudiant).
 */
#[IsGranted('ROLE_STUDENT')]
final class EtudiantAbsenceController extends AbstractController
{
    #[Route('/student/absences', name: 'app_student_absences', methods: ['GET'])]
    public function index(
        EtudiantRepository $etudiantRepository,
        AbsenceRepository $absenceRepository
    ): Response {
        // Uniquement le profil lié au compte connecté : aucun identifiant en paramètre.
        $etudiant = $etudiantRepository->findOneBy(['user' => $this->getUser()]);

        return $this->render('etudiant_absence/index.html.twig', [
            'etudiant' => $etudiant,
            'absences' => $etudiant ? $absenceRepository->rechercher(['etudiant' => $etudiant]) : [],
            'stats' => $etudiant ? $absenceRepository->statistiques(['etudiant' => $etudiant]) : null,
        ]);
    }
}
