<?php

namespace App\Controller;

use App\Entity\Professeur;
use App\Entity\Seance;
use App\Repository\AbsenceRepository;
use App\Repository\GroupeRepository;
use App\Repository\MatiereRepository;
use App\Repository\ProfesseurRepository;
use App\Security\Voter\SeanceVoter;
use App\Service\AppelService;
use App\Service\EmploiDuTempsService;
use App\Service\OccurrenceVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace professeur : appel des séances et historique des absences.
 * (Également protégé par access_control : ^/professor → ROLE_PROFESSOR.)
 */
#[Route('/professor')]
#[IsGranted('ROLE_PROFESSOR')]
final class ProfesseurAbsenceController extends AbstractController
{
    /** Nombre de semaines passées proposées pour l'appel. */
    private const SEMAINES_RECENTES = 2;

    #[Route('/absences', name: 'app_professor_absences', methods: ['GET'])]
    public function index(
        Request $request,
        ProfesseurRepository $professeurRepository,
        AbsenceRepository $absenceRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository,
        EmploiDuTempsService $emploiDuTemps
    ): Response {
        $professeur = $this->professeurConnecte($professeurRepository);

        // Filtres de l'historique, toujours restreints au professeur connecté.
        $filtres = ['professeur' => $professeur];
        $saisie = [];
        foreach (['groupe' => $groupeRepository, 'matiere' => $matiereRepository] as $nom => $repository) {
            $valeur = $request->query->getString($nom);
            if (ctype_digit($valeur) && ($entite = $repository->find((int) $valeur)) !== null) {
                $filtres[$nom] = $entite;
                $saisie[$nom] = $valeur;
            }
        }
        foreach (['du', 'au'] as $nom) {
            $valeur = $request->query->getString($nom);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
            if ($date !== false && $date->format('Y-m-d') === $valeur) {
                $filtres[$nom] = $date;
                $saisie[$nom] = $valeur;
            }
        }

        // Séances récentes (jusqu'à aujourd'hui) pour faire ou corriger l'appel.
        $aujourdhui = new \DateTimeImmutable('today');
        $lundi = $emploiDuTemps->lundi(null, $aujourdhui);
        $occurrences = [];
        for ($i = 0; $i < self::SEMAINES_RECENTES; ++$i) {
            foreach ($emploiDuTemps->semaine($lundi->modify('-' . (7 * $i) . ' days'), professeur: $professeur)['jours'] as $jour) {
                foreach ($jour['occurrences'] as $occ) {
                    if ($occ['date'] <= $aujourdhui) {
                        $occurrences[] = $occ;
                    }
                }
            }
        }
        usort($occurrences, static fn (array $a, array $b) => [$b['date'], $b['debut']] <=> [$a['date'], $a['debut']]);

        $seanceIds = array_values(array_unique(array_map(static fn (array $o) => $o['seance']->getId(), $occurrences)));
        $absents = $absenceRepository->compterParOccurrence(
            $seanceIds,
            $lundi->modify('-' . (7 * (self::SEMAINES_RECENTES - 1)) . ' days'),
            $aujourdhui
        );

        // Listes des filtres : seulement les groupes/matières du professeur.
        $groupes = [];
        $matieres = [];
        foreach ($professeur->getSeances() as $seance) {
            $groupes[$seance->getGroupe()->getId()] = $seance->getGroupe();
            $matieres[$seance->getMatiere()->getId()] = $seance->getMatiere();
        }

        return $this->render('professeur_absence/index.html.twig', [
            'professeur' => $professeur,
            'occurrences' => $occurrences,
            'absents' => $absents,
            'absences' => $absenceRepository->rechercher($filtres),
            'stats' => $absenceRepository->statistiques($filtres, 5),
            'saisie' => $saisie,
            'groupes' => $groupes,
            'matieres' => $matieres,
        ]);
    }

    #[Route(
        '/seances/{id}/appel/{date}',
        name: 'app_professor_appel',
        methods: ['GET', 'POST'],
        requirements: ['id' => '\d+', 'date' => '\d{4}-\d{2}-\d{2}']
    )]
    public function appel(
        Seance $seance,
        string $date,
        Request $request,
        AppelService $appelService,
        AbsenceRepository $absenceRepository,
        OccurrenceVerifier $occurrenceVerifier
    ): Response {
        // Seul le professeur de la séance peut faire l'appel.
        $this->denyAccessUnlessGranted(SeanceVoter::APPEL, $seance);

        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($jour === false || $jour->format('Y-m-d') !== $date) {
            throw $this->createNotFoundException('Date invalide.');
        }

        $erreur = $occurrenceVerifier->erreur($seance, $jour);

        if ($request->isMethod('POST') && $erreur === null) {
            if (!$this->isCsrfTokenValid('appel_' . $seance->getId() . '_' . $date, $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $absents = $request->getPayload()->all('absents');
            $bilan = $appelService->enregistrer($seance, $jour, array_values(array_filter($absents, 'is_scalar')));

            $message = sprintf(
                'Appel enregistré : %d absence(s) ajoutée(s), %d retirée(s).',
                $bilan['ajoutees'],
                $bilan['supprimees']
            );
            if ($bilan['justifieesConservees'] > 0) {
                $message .= sprintf(' %d absence(s) justifiée(s) par l’administration conservée(s).', $bilan['justifieesConservees']);
            }
            $this->addFlash('success', $message);

            return $this->redirectToRoute('app_professor_appel', ['id' => $seance->getId(), 'date' => $date], Response::HTTP_SEE_OTHER);
        }

        return $this->render('professeur_absence/appel.html.twig', [
            'seance' => $seance,
            'date' => $jour,
            'erreur' => $erreur,
            'etudiants' => $erreur === null ? $appelService->etudiants($seance) : [],
            'absences' => $erreur === null ? $absenceRepository->findPourOccurrence($seance, $jour) : [],
        ], new Response(status: $erreur !== null && $request->isMethod('POST') ? 422 : 200));
    }

    private function professeurConnecte(ProfesseurRepository $professeurRepository): Professeur
    {
        $professeur = $professeurRepository->findOneBy(['user' => $this->getUser()]);

        if ($professeur === null) {
            throw $this->createAccessDeniedException('Aucun profil professeur n’est associé à ce compte.');
        }

        return $professeur;
    }
}
