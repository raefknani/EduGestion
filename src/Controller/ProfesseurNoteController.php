<?php

namespace App\Controller;

use App\Entity\Note;
use App\Entity\Professeur;
use App\Form\NoteType;
use App\Repository\NoteRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\SeanceRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/professor/notes')]
#[IsGranted('ROLE_PROFESSOR')]
final class ProfesseurNoteController extends AbstractController
{
    #[Route('', name: 'app_professor_notes', methods: ['GET'])]
    public function index(ProfesseurRepository $professeurRepository, NoteRepository $noteRepository): Response
    {
        $professeur = $this->professeurConnecte($professeurRepository);

        return $this->render('note/professor_index.html.twig', [
            'professeur' => $professeur,
            'notes' => $noteRepository->findForProfesseur($professeur),
        ]);
    }

    #[Route('/new', name: 'app_professor_note_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        ProfesseurRepository $professeurRepository,
        SeanceRepository $seanceRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $professeur = $this->professeurConnecte($professeurRepository);
        $note = (new Note())->setProfesseur($professeur);
        $form = $this->createForm(NoteType::class, $note, ['professeur' => $professeur]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $note->setProfesseur($professeur);
            $this->validerContexte($note, $form, $professeur, $seanceRepository);

            if ($form->isValid()) {
                try {
                    $entityManager->persist($note);
                    $entityManager->flush();
                    $this->addFlash('success', 'La note a été ajoutée avec succès.');

                    return $this->redirectToRoute('app_professor_notes', [], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Cette évaluation est déjà enregistrée pour cet étudiant et cette matière.'));
                }
            }
        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('note/professor_form.html.twig', [
            'form' => $form,
            'titre' => 'Ajouter une note',
            'button_label' => 'Enregistrer',
        ], new Response(status: $status));
    }

    #[Route('/{id<\d+>}/edit', name: 'app_professor_note_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Note $note,
        ProfesseurRepository $professeurRepository,
        SeanceRepository $seanceRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $professeur = $this->professeurConnecte($professeurRepository);
        if ($note->getProfesseur()?->getId() !== $professeur->getId()) {
            throw $this->createAccessDeniedException('Vous ne pouvez modifier que vos propres notes.');
        }

        $form = $this->createForm(NoteType::class, $note, ['professeur' => $professeur]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $note->setProfesseur($professeur);
            $this->validerContexte($note, $form, $professeur, $seanceRepository);

            if ($form->isValid()) {
                try {
                    $entityManager->flush();
                    $this->addFlash('success', 'La note a été modifiée avec succès.');

                    return $this->redirectToRoute('app_professor_notes', [], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Cette évaluation est déjà enregistrée pour cet étudiant et cette matière.'));
                }
            }
        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('note/professor_form.html.twig', [
            'form' => $form,
            'titre' => 'Modifier une note',
            'button_label' => 'Enregistrer les modifications',
        ], new Response(status: $status));
    }

    private function professeurConnecte(ProfesseurRepository $professeurRepository): Professeur
    {
        $professeur = $professeurRepository->findOneBy(['user' => $this->getUser()]);
        if ($professeur === null) {
            throw $this->createAccessDeniedException('Aucun profil professeur n’est associé à ce compte.');
        }

        return $professeur;
    }

    private function validerContexte(
        Note $note,
        FormInterface $form,
        Professeur $professeur,
        SeanceRepository $seanceRepository
    ): void {
        $groupe = $note->getEtudiant()?->getGroupe();
        $note->setGroupe($groupe)->setProfesseur($professeur);

        if ($groupe === null) {
            $form->addError(new FormError("L'étudiant doit appartenir à un groupe pour recevoir une note."));

            return;
        }

        if ($note->getMatiere() !== null
            && !$seanceRepository->professeurAutorise($professeur, $note->getMatiere(), $groupe)
        ) {
            $form->addError(new FormError('Vous n’êtes pas affecté à cette matière pour le groupe de cet étudiant.'));
        }
    }
}
