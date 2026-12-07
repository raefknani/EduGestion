<?php

namespace App\Controller;

use App\Entity\Salle;
use App\Form\SalleType;
use App\Repository\SalleRepository;
use App\Service\CreneauSeance;
use App\Service\SalleDisponibiliteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/salles')]
#[IsGranted('ROLE_ADMIN')]
final class SalleController extends AbstractController
{
    

#[Route('/', name: 'app_salle_index', methods: ['GET'])]
public function index(
    Request $request,
    SalleRepository $salleRepository,
    SalleDisponibiliteService $disponibiliteService
): Response {
    $search = trim($request->query->get('search', ''));
    $disponible = $request->query->get('disponible', '');
    $capacite = $request->query->get('capacite', '');

    $qb = $salleRepository->createQueryBuilder('s');

    // Filter by classroom number
    if ($search !== '') {
        $qb->andWhere('LOWER(s.numero) LIKE LOWER(:search)')
           ->setParameter('search', '%' . $search . '%');
    }

    // Filter by availability
    if ($disponible === '1' || $disponible === '0') {
        $qb->andWhere('s.disponible = :disponible')
           ->setParameter('disponible', $disponible === '1');
    }

    // Filter by minimum capacity
    if ($capacite !== '' && ctype_digit($capacite)) {
        $qb->andWhere('s.capacite >= :capacite')
           ->setParameter('capacite', (int) $capacite);
    }

    $salles = $qb->getQuery()->getResult();

    
// Date et horaires sélectionnés
$dateTexte = (string) $request->query->get(
    'date',
    (new \DateTimeImmutable('today'))->format('Y-m-d')
);

$debutTexte = (string) $request->query->get(
    'heureDebut',
    '08:30'
);

$finTexte = (string) $request->query->get(
    'heureFin',
    '10:00'
);

// Conversion et validation
$date = \DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $dateTexte
);

$heureDebut = \DateTimeImmutable::createFromFormat(
    '!H:i',
    $debutTexte
);

$heureFin = \DateTimeImmutable::createFromFormat(
    '!H:i',
    $finTexte
);

$valides =
    $date !== false &&
    $date->format('Y-m-d') === $dateTexte &&
    $heureDebut !== false &&
    $heureDebut->format('H:i') === $debutTexte &&
    $heureFin !== false &&
    $heureFin->format('H:i') === $finTexte &&
    $debutTexte < $finTexte;

if (!$valides) {
    $this->addFlash(
        'danger',
        'Veuillez sélectionner une date et des horaires valides.'
    );

    return $this->redirectToRoute('app_salle_index');
}

// Disponibilité de toutes les salles en une seule analyse
// (requêtes groupées au lieu d'un appel par salle).
$analyse = $disponibiliteService->analyser(
    CreneauSeance::pourDate($date, $heureDebut, $heureFin)
);

$disponibilites = [];
$raisons = [];

foreach ($analyse['salles'] as $resultat) {
    $id = $resultat->salle->getId();
    // Même sens qu'avant : libre = aucune séance active sur le créneau.
    $disponibilites[$id] = !$resultat->estOccupee();
    $raisons[$id] = $resultat->conflits;
}


    return $this->render('salle/index.html.twig', [
        'disponibilites' => $disponibilites,
        'conflitsParSalle' => $raisons,
'dateSelectionnee' => $dateTexte,
'heureDebutSelectionnee' => $debutTexte,
'heureFinSelectionnee' => $finTexte,
        'salles' => $salles,
        'search' => $search,
        'disponible' => $disponible,
        'capacite' => $capacite,
    ]);
}


    #[Route('/new', name: 'app_salle_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $salle = new Salle();
        $form = $this->createForm(SalleType::class, $salle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($salle);
            $entityManager->flush();
            $this->addFlash(
    'success',
    'La salle a été ajoutée avec succès !'
);

            return $this->redirectToRoute('app_salle_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('salle/new.html.twig', [
            'salle' => $salle,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_salle_show', methods: ['GET'])]
    public function show(Salle $salle): Response
    {
        return $this->render('salle/show.html.twig', [
            'salle' => $salle,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_salle_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Salle $salle, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SalleType::class, $salle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash(
    'success',
    'La salle a été modifiée avec succès !'
);

            return $this->redirectToRoute('app_salle_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('salle/edit.html.twig', [
            'salle' => $salle,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_salle_delete', methods: ['POST'])]
    public function delete(Request $request, Salle $salle, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$salle->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($salle);
            $entityManager->flush();
            $this->addFlash(
    'success',
    'La salle a été supprimée avec succès !'
);
        }

        return $this->redirectToRoute('app_salle_index', [], Response::HTTP_SEE_OTHER);
    }
}