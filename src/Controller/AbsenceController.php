<?php

namespace App\Controller;

use App\Entity\Absence;
use App\Form\AbsenceType;
use App\Repository\AbsenceRepository;
use App\Repository\EtudiantRepository;
use App\Repository\GroupeRepository;
use App\Repository\MatiereRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[Route('/absence')]
#[IsGranted('ROLE_ADMIN')]
final class AbsenceController extends AbstractController
{
    #[Route('/', name: 'app_absence_index', methods: ['GET'])]
    public function index(
        Request $request,
        AbsenceRepository $absenceRepository,
        EtudiantRepository $etudiantRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository
    ): Response {
        [$filtres, $saisie] = $this->lireFiltres($request, $etudiantRepository, $groupeRepository, $matiereRepository);

        return $this->render('absence/index.html.twig', [
            'absences' => $absenceRepository->rechercher($filtres),
            'stats' => $absenceRepository->statistiques($filtres, 5),
            'saisie' => $saisie,
            ...$this->listesFiltres($etudiantRepository, $groupeRepository, $matiereRepository),
        ]);
    }

    #[Route('/statistiques', name: 'app_absence_statistiques', methods: ['GET'])]
    public function statistiques(
        Request $request,
        AbsenceRepository $absenceRepository,
        EtudiantRepository $etudiantRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository
    ): Response {
        [$filtres, $saisie] = $this->lireFiltres($request, $etudiantRepository, $groupeRepository, $matiereRepository);

        return $this->render('absence/statistiques.html.twig', [
            'stats' => $absenceRepository->statistiques($filtres, 15),
            'saisie' => $saisie,
            ...$this->listesFiltres($etudiantRepository, $groupeRepository, $matiereRepository),
        ]);
    }

    #[Route('/new', name: 'app_absence_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $absence = new Absence();
        $form = $this->createForm(AbsenceType::class, $absence);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($absence);
            $entityManager->flush();
            $this->addFlash('success', "L'absence a été ajoutée avec succès !");

            return $this->redirectToRoute('app_absence_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('absence/new.html.twig', [
            'absence' => $absence,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_absence_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Absence $absence): Response
    {
        return $this->render('absence/show.html.twig', [
            'absence' => $absence,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_absence_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Request $request, Absence $absence, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(AbsenceType::class, $absence);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', "L'absence a été modifiée avec succès !");

            return $this->redirectToRoute('app_absence_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('absence/edit.html.twig', [
            'absence' => $absence,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_absence_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Absence $absence, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$absence->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($absence);
            $entityManager->flush();
            $this->addFlash('success', "L'absence a été supprimée avec succès !");
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide : absence non supprimée.');
        }

        return $this->redirectToRoute('app_absence_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>} [filtres pour le repository, valeurs saisies pour le formulaire]
     */
    private function lireFiltres(
        Request $request,
        EtudiantRepository $etudiantRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository
    ): array {
        $q = $request->query;
        $saisie = [];
        $filtres = [];

        foreach (['etudiant' => $etudiantRepository, 'groupe' => $groupeRepository, 'matiere' => $matiereRepository] as $nom => $repository) {
            $valeur = $q->getString($nom);
            if (ctype_digit($valeur) && ($entite = $repository->find((int) $valeur)) !== null) {
                $filtres[$nom] = $entite;
                $saisie[$nom] = $valeur;
            }
        }

        foreach (['du', 'au'] as $nom) {
            $valeur = $q->getString($nom);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
            if ($date !== false && $date->format('Y-m-d') === $valeur) {
                $filtres[$nom] = $date;
                $saisie[$nom] = $valeur;
            }
        }

        $justifiee = $q->getString('justifiee');
        if ($justifiee === '1' || $justifiee === '0') {
            $filtres['justifiee'] = $justifiee === '1';
            $saisie['justifiee'] = $justifiee;
        }

        return [$filtres, $saisie];
    }

    private function listesFiltres(
        EtudiantRepository $etudiantRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository
    ): array {
        return [
            'etudiants' => $etudiantRepository->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
            'groupes' => $groupeRepository->findBy([], ['nom' => 'ASC']),
            'matieres' => $matiereRepository->findBy([], ['nom' => 'ASC']),
        ];
    }
}