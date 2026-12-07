<?php

namespace App\Controller;

use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Note;
use App\Entity\Professeur;
use App\Form\NoteType;
use App\Repository\GroupeRepository;
use App\Repository\MatiereRepository;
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

#[Route('/note')]
#[IsGranted('ROLE_ADMIN')]
final class NoteController extends AbstractController
{
    #[Route('/', name: 'app_note_index', methods: ['GET'])]
    public function index(
        Request $request,
        NoteRepository $noteRepository,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository,
        ProfesseurRepository $professeurRepository
    ): Response {
        $filtres = $this->lireFiltres(
            $request,
            $groupeRepository,
            $matiereRepository,
            $professeurRepository
        );
        $notes = $noteRepository->rechercher($filtres);

        return $this->render('note/index.html.twig', [
            'notes' => $notes,
            'stats' => $this->calculerStatistiques($notes),
            'filtres' => array_map(
                static fn (object $entite): string => (string) $entite->getId(),
                $filtres
            ),
            'groupes' => $groupeRepository->findBy([], ['nom' => 'ASC']),
            'matieres' => $matiereRepository->findBy([], ['nom' => 'ASC']),
            'professeurs' => $professeurRepository->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
        ]);
    }

    #[Route('/new', name: 'app_note_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        SeanceRepository $seanceRepository
    ): Response {
        $note = new Note();
        $form = $this->createForm(NoteType::class, $note, ['admin_mode' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->validerContexte($note, $form, $seanceRepository);

            if ($form->isValid()) {
                try {
                    $entityManager->persist($note);
                    $entityManager->flush();
                    $this->addFlash('success', 'La note a été ajoutée avec succès.');

                    return $this->redirectToRoute('app_note_index', [], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Cette évaluation est déjà enregistrée pour cet étudiant et cette matière.'));
                }
            }
        }

        return $this->render('note/new.html.twig', [
            'note' => $note,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}', name: 'app_note_show', methods: ['GET'])]
    public function show(Note $note): Response
    {
        return $this->render('note/show.html.twig', [
            'note' => $note,
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'app_note_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Note $note,
        EntityManagerInterface $entityManager,
        SeanceRepository $seanceRepository
    ): Response {
        $form = $this->createForm(NoteType::class, $note, ['admin_mode' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->validerContexte($note, $form, $seanceRepository);

            if ($form->isValid()) {
                try {
                    $entityManager->flush();
                    $this->addFlash('success', 'La note a été modifiée avec succès.');

                    return $this->redirectToRoute('app_note_index', [], Response::HTTP_SEE_OTHER);
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('Cette évaluation est déjà enregistrée pour cet étudiant et cette matière.'));
                }
            }
        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return $this->render('note/edit.html.twig', [
            'note' => $note,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/{id<\d+>}', name: 'app_note_delete', methods: ['POST'])]
    public function delete(Request $request, Note $note, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$note->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($note);
            $entityManager->flush();
            $this->addFlash('success', 'La note a été supprimée avec succès.');
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide : note non supprimée.');
        }

        return $this->redirectToRoute('app_note_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array<string, Groupe|Matiere|Professeur>
     */
    private function lireFiltres(
        Request $request,
        GroupeRepository $groupeRepository,
        MatiereRepository $matiereRepository,
        ProfesseurRepository $professeurRepository
    ): array {
        $filtres = [];
        foreach ([
            'groupe' => $groupeRepository,
            'matiere' => $matiereRepository,
            'professeur' => $professeurRepository,
        ] as $nom => $repository) {
            $id = $request->query->getString($nom);
            if (ctype_digit($id) && ($entite = $repository->find((int) $id)) !== null) {
                $filtres[$nom] = $entite;
            }
        }

        return $filtres;
    }

    private function validerContexte(Note $note, FormInterface $form, SeanceRepository $seanceRepository): void
    {
        $groupe = $note->getEtudiant()?->getGroupe();
        $note->setGroupe($groupe);

        if ($groupe === null) {
            $form->addError(new FormError("L'étudiant doit appartenir à un groupe pour recevoir une note."));

            return;
        }

        $professeur = $note->getProfesseur();
        $matiere = $note->getMatiere();
        if ($professeur !== null && $matiere !== null
            && !$seanceRepository->professeurAutorise($professeur, $matiere, $groupe)
        ) {
            $form->addError(new FormError('Ce professeur n’est pas affecté à cette matière pour le groupe de cet étudiant.'));
        }
    }

    /**
     * @param list<Note> $notes
     *
     * @return array{total: int, moyenne: float, parMatiere: list<array{matiere: Matiere, total: int, moyenne: float}>}
     */
    private function calculerStatistiques(array $notes): array
    {
        $total = \count($notes);
        $somme = 0.0;
        $parMatiere = [];

        foreach ($notes as $note) {
            $matiere = $note->getMatiere();
            $noteObtenue = $note->getNote() ?? 0.0;
            $somme += $noteObtenue;
            if ($matiere === null) {
                continue;
            }
            $id = $matiere->getId();
            $parMatiere[$id] ??= ['matiere' => $matiere, 'total' => 0, 'somme' => 0.0];
            ++$parMatiere[$id]['total'];
            $parMatiere[$id]['somme'] += $noteObtenue;
        }

        $moyennes = [];
        foreach ($parMatiere as $stat) {
            $moyennes[] = [
                'matiere' => $stat['matiere'],
                'total' => $stat['total'],
                'moyenne' => round($stat['somme'] / $stat['total'], 2),
            ];
        }

        return [
            'total' => $total,
            'moyenne' => $total > 0 ? round($somme / $total, 2) : 0.0,
            'parMatiere' => $moyennes,
        ];
    }
}
