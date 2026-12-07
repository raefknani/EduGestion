<?php

namespace App\Controller;

use App\Repository\GroupeRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\SalleRepository;
use App\Service\EmploiDuTempsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Emploi du temps hebdomadaire côté administration,
 * filtrable par groupe, professeur et salle.
 */
#[IsGranted('ROLE_ADMIN')]
final class EmploiDuTempsController extends AbstractController
{
    #[Route('/admin/emploi-du-temps', name: 'app_admin_emploi_du_temps', methods: ['GET'])]
    public function index(
        Request $request,
        EmploiDuTempsService $emploiDuTemps,
        GroupeRepository $groupeRepository,
        ProfesseurRepository $professeurRepository,
        SalleRepository $salleRepository
    ): Response {
        $id = static fn (string $nom): ?int => ctype_digit($request->query->getString($nom))
            ? $request->query->getInt($nom)
            : null;

        $groupe = $id('groupe') !== null ? $groupeRepository->find($id('groupe')) : null;
        $professeur = $id('professeur') !== null ? $professeurRepository->find($id('professeur')) : null;
        $salle = $id('salle') !== null ? $salleRepository->find($id('salle')) : null;

        $lundi = $emploiDuTemps->lundi($request->query->getString('week'));

        // Filtres conservés lors de la navigation entre semaines.
        $filtres = array_filter([
            'groupe' => $groupe?->getId(),
            'professeur' => $professeur?->getId(),
            'salle' => $salle?->getId(),
        ]);

        return $this->render('emploi_du_temps/admin.html.twig', [
            'edt' => $emploiDuTemps->semaine($lundi, $groupe, $professeur, $salle),
            'lundi' => $lundi,
            'filtres' => $filtres,
            'groupe' => $groupe,
            'professeur' => $professeur,
            'salle' => $salle,
            'groupes' => $groupeRepository->findBy([], ['nom' => 'ASC']),
            'professeurs' => $professeurRepository->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
            'salles' => $salleRepository->findBy([], ['numero' => 'ASC']),
        ]);
    }
}
