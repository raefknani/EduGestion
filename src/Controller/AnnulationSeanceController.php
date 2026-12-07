<?php

namespace App\Controller;

use App\Entity\AnnulationSeance;
use App\Form\AnnulationSeanceType;
use App\Repository\AnnulationSeanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/annulation/seance')]
final class AnnulationSeanceController extends AbstractController
{
    #[Route(name: 'app_annulation_seance_index', methods: ['GET'])]
    public function index(AnnulationSeanceRepository $annulationSeanceRepository): Response
    {
        return $this->render('annulation_seance/index.html.twig', [
            'annulation_seances' => $annulationSeanceRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_annulation_seance_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $annulationSeance = new AnnulationSeance();
        $form = $this->createForm(AnnulationSeanceType::class, $annulationSeance);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($annulationSeance);
            $entityManager->flush();

            return $this->redirectToRoute('app_annulation_seance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('annulation_seance/new.html.twig', [
            'annulation_seance' => $annulationSeance,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_annulation_seance_show', methods: ['GET'])]
    public function show(AnnulationSeance $annulationSeance): Response
    {
        return $this->render('annulation_seance/show.html.twig', [
            'annulation_seance' => $annulationSeance,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_annulation_seance_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, AnnulationSeance $annulationSeance, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(AnnulationSeanceType::class, $annulationSeance);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_annulation_seance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('annulation_seance/edit.html.twig', [
            'annulation_seance' => $annulationSeance,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_annulation_seance_delete', methods: ['POST'])]
    public function delete(Request $request, AnnulationSeance $annulationSeance, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$annulationSeance->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($annulationSeance);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_annulation_seance_index', [], Response::HTTP_SEE_OTHER);
    }
}