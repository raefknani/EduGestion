<?php

namespace App\Controller;

use App\Entity\Etudiant;
use App\Entity\User;
use App\Form\EtudiantType;
use App\Repository\EtudiantRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/etudiants')]
#[IsGranted('ROLE_ADMIN')]
final class EtudiantController extends AbstractController
{
    #[Route(name: 'app_etudiant_index', methods: ['GET'])]
    public function index(EtudiantRepository $etudiantRepository): Response
    {
        return $this->render('etudiant/index.html.twig', [
            'etudiants' => $etudiantRepository->findAll(),
        ]);
    }

    
#[Route('/new', name: 'app_etudiant_new', methods: ['GET', 'POST'])]
public function new(
    Request $request,
    EntityManagerInterface $entityManager,
    UserRepository $userRepository,
    UserPasswordHasherInterface $passwordHasher
): Response {
    $etudiant = new Etudiant();

    $form = $this->createForm(EtudiantType::class, $etudiant, [
        'is_edit' => false,
    ]);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {

        $email = mb_strtolower(trim($form->get('email')->getData()));


        $plainPassword = $form->get('plainPassword')->getData();

        // Check that the email is not already used.
        $existingUser = $userRepository->findOneBy([
            'email' => $email,
        ]);

        if ($existingUser !== null) {
            $form->get('email')->addError(
                new FormError('Cette adresse email existe déjà.')
            );
        }

        if ($form->isValid()) {

            // Create the login account.
            $user = new User();

            $user->setEmail($email);
            $user->setRoles(['ROLE_STUDENT']);

            $hashedPassword = $passwordHasher->hashPassword(
                $user,
                $plainPassword
            );

            $user->setPassword($hashedPassword);

            // Associate the student with the new account.
            $etudiant->setUser($user);

            // Save both entities in one flush.
            $entityManager->persist($user);
            $entityManager->persist($etudiant);
            $entityManager->flush();

            $this->addFlash(
                'success',
                'Étudiant et compte utilisateur créés avec succès.'
            );

            return $this->redirectToRoute(
                'app_etudiant_index',
                [],
                Response::HTTP_SEE_OTHER
            );
        }
    }

    return $this->render('etudiant/new.html.twig', [
        'etudiant' => $etudiant,
        'form' => $form,
    ]);
}


    #[Route('/{id}', name: 'app_etudiant_show', methods: ['GET'])]
    public function show(Etudiant $etudiant): Response
    {
        return $this->render('etudiant/show.html.twig', [
            'etudiant' => $etudiant,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_etudiant_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Etudiant $etudiant, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(EtudiantType::class, $etudiant, [
            'is_edit' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_etudiant_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('etudiant/edit.html.twig', [
            'etudiant' => $etudiant,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_etudiant_delete', methods: ['POST'])]
    public function delete(Request $request, Etudiant $etudiant, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$etudiant->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($etudiant);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_etudiant_index', [], Response::HTTP_SEE_OTHER);
    }
}