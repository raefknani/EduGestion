<?php

namespace App\Controller;

use App\Repository\EtudiantRepository;
use App\Repository\NoteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student/notes')]
#[IsGranted('ROLE_STUDENT')]
final class EtudiantNoteController extends AbstractController
{
    #[Route('', name: 'app_student_notes', methods: ['GET'])]
    public function index(
        EtudiantRepository $etudiantRepository,
        NoteRepository $noteRepository
    ): Response {
        $etudiant = $etudiantRepository->findOneBy(['user' => $this->getUser()]);
        $notes = $etudiant === null ? [] : $noteRepository->findForEtudiant($etudiant);
        $parMatiere = [];
        $total = 0.0;

        foreach ($notes as $note) {
            $matiere = $note->getMatiere();
            $id = $matiere->getId();
            $parMatiere[$id] ??= ['matiere' => $matiere, 'nombre' => 0, 'somme' => 0.0];
            ++$parMatiere[$id]['nombre'];
            $parMatiere[$id]['somme'] += $note->getNote() ?? 0.0;
            $total += $note->getNote() ?? 0.0;
        }

        $moyennes = [];
        foreach ($parMatiere as $stat) {
            $moyennes[] = [
                'matiere' => $stat['matiere'],
                'nombre' => $stat['nombre'],
                'moyenne' => round($stat['somme'] / $stat['nombre'], 2),
            ];
        }

        return $this->render('note/student_index.html.twig', [
            'etudiant' => $etudiant,
            'notes' => $notes,
            'moyennes' => $moyennes,
            'moyenneGenerale' => \count($notes) > 0 ? round($total / \count($notes), 2) : null,
        ]);
    }
}
