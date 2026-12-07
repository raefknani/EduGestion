<?php

namespace App\Controller;

use App\Repository\AbsenceRepository;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\EtudiantRepository;
use App\Repository\GroupeRepository;
use App\Repository\MatiereRepository;
use App\Repository\NoteRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\SalleRepository;
use App\Repository\SeanceRepository;
use App\Service\EmploiDuTempsService;
use App\Service\SalleDisponibiliteService;
use App\Service\StatistiquesPresenceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'app_admin_dashboard')]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(
        EtudiantRepository $etudiantRepository,
        ProfesseurRepository $professeurRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository,
        SalleRepository $salleRepository,
        SeanceRepository $seanceRepository,
        AnnulationSeanceRepository $annulationRepository,
        AbsenceRepository $absenceRepository,
        NoteRepository $noteRepository
    ): Response {
        return $this->render('dashboard/admin.html.twig', [
            'totaux' => [
                'etudiants' => $etudiantRepository->count([]),
                'professeurs' => $professeurRepository->count([]),
                'groupes' => $groupeRepository->count([]),
                'matieres' => $matiereRepository->count([]),
                'salles' => $salleRepository->count([]),
                'seances' => $seanceRepository->count([]),
                'annulations' => $annulationRepository->count([]),
            ],
            'absences' => $absenceRepository->statistiques(),
            'notes' => $noteRepository->statistiquesGenerales(),
        ]);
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
        AbsenceRepository $absenceRepository,
        NoteRepository $noteRepository,
        EmploiDuTempsService $emploiDuTemps
    ): Response {
        // Uniquement le profil lié au compte connecté.
        $etudiant = $etudiantRepository->findOneBy(['user' => $this->getUser()]);
        $lundi = $emploiDuTemps->lundi($request->query->getString('week'));
        $maintenant = new \DateTimeImmutable('now');

        return $this->render('dashboard/student.html.twig', [
            'etudiant' => $etudiant,
            'lundi' => $lundi,
            'edt' => $etudiant?->getGroupe() !== null
                ? $emploiDuTemps->semaine($lundi, groupe: $etudiant->getGroupe())
                : null,
            'prochainesSeances' => $etudiant?->getGroupe() !== null
                ? $emploiDuTemps->prochainesSeances($maintenant, groupe: $etudiant->getGroupe())
                : [],
            'nombreAbsences' => $etudiant !== null
                ? $absenceRepository->count(['etudiant' => $etudiant])
                : 0,
            'resumeNotes' => $etudiant !== null
                ? $noteRepository->resumePourEtudiant($etudiant)
                : ['total' => 0, 'moyenne' => null, 'parMatiere' => []],
            'dernieresNotes' => $etudiant !== null
                ? $noteRepository->findDernieresPourEtudiant($etudiant)
                : [],
        ]);
    }

    #[Route('/professor', name: 'app_professor_dashboard')]
    #[IsGranted('ROLE_PROFESSOR')]
    public function professor(
        Request $request,
        ProfesseurRepository $professeurRepository,
        SeanceRepository $seanceRepository,
        EmploiDuTempsService $emploiDuTemps,
        StatistiquesPresenceService $presenceService
    ): Response {
        // Uniquement le profil lié au compte connecté.
        $professeur = $professeurRepository->findOneBy(['user' => $this->getUser()]);
        $lundi = $emploiDuTemps->lundi($request->query->getString('week'));
        $maintenant = new \DateTimeImmutable('now');
        $finPeriodePresence = $maintenant->setTime(0, 0)->modify('-1 day');
        $debutPeriodePresence = $finPeriodePresence->modify('-29 days');

        return $this->render('dashboard/professor.html.twig', [
            'professeur' => $professeur,
            'lundi' => $lundi,
            'edt' => $professeur !== null
                ? $emploiDuTemps->semaine($lundi, professeur: $professeur)
                : null,
            'statistiquesSeances' => $professeur !== null
                ? $seanceRepository->statistiquesPourProfesseur($professeur)
                : ['groupes' => 0, 'matieres' => 0, 'seances' => 0],
            'prochainesSeances' => $professeur !== null
                ? $emploiDuTemps->prochainesSeances($maintenant, professeur: $professeur)
                : [],
            'presence' => $professeur !== null
                ? $presenceService->pourProfesseur($professeur, $debutPeriodePresence, $finPeriodePresence)
                : null,
        ]);
    }
}
