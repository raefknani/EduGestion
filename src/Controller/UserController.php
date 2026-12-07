<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Validator\Constraints as Assert;
#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
class UserController extends AbstractController
{
    #[Route('', name: 'app_user_index', methods: ['GET'])]
    public function index(
        UserRepository $userRepository
    ): Response {
        return $this->render('user/index.html.twig', [
            'users' => $userRepository->findBy([], ['id' => 'DESC']),
        ]);
    }

    #[Route('/new', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository
    ): Response {
        $user = new User();

        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $email = $user->getEmail();

            if ($userRepository->findOneBy(['email' => $email])) {
                $form->get('email')->addError(
                    new \Symfony\Component\Form\FormError(
                        'Cette adresse email est déjà utilisée.'
                    )
                );
            } else {

                $role = $form->get('role')->getData();
                $plainPassword = $form->get('plainPassword')->getData();

                $user->setRoles([$role]);

                $hashedPassword = $passwordHasher->hashPassword(
                    $user,
                    $plainPassword
                );

                $user->setPassword($hashedPassword);

                $entityManager->persist($user);
                $entityManager->flush();

                $this->addFlash(
                    'success',
                    'Utilisateur créé avec succès.'
                );

                return $this->redirectToRoute('app_user_index');
            }
        }

        return $this->render('user/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }


#[Route('/{id}/edit', name: 'app_user_edit', methods: ['GET', 'POST'])]
#[IsGranted('ROLE_ADMIN')]
public function edit(
    Request $request,
    User $user,
    UserRepository $userRepository,
    EntityManagerInterface $entityManager
): Response {
    $roles = $user->getRoles();

    $roleActuel = 'ROLE_STUDENT';

    if (in_array('ROLE_ADMIN', $roles, true)) {
        $roleActuel = 'ROLE_ADMIN';
    } elseif (in_array('ROLE_PROFESSOR', $roles, true)) {
        $roleActuel = 'ROLE_PROFESSOR';
    }

    $form = $this->createFormBuilder(null)
        ->add('email', EmailType::class, [
            'label' => 'Adresse email',
            'data' => $user->getEmail(),
            'constraints' => [
                new \Symfony\Component\Validator\Constraints\NotBlank(),
                new \Symfony\Component\Validator\Constraints\Email(),
            ],
        ])
        ->add('role', ChoiceType::class, [
            'label' => 'Rôle utilisateur',
            'choices' => [
                'Administrateur' => 'ROLE_ADMIN',
                'Étudiant' => 'ROLE_STUDENT',
                'Professeur' => 'ROLE_PROFESSOR',
            ],
            'data' => $roleActuel,
            'multiple' => false,
            'expanded' => false,
        ])
        ->getForm();

    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {

        $email = mb_strtolower(
            trim($form->get('email')->getData())
        );

        $nouveauRole = $form->get('role')->getData();

        // Vérifier si l'email est déjà utilisé
        $existant = $userRepository->findOneBy([
            'email' => $email,
        ]);

        if ($existant && $existant->getId() !== $user->getId()) {
            $form->get('email')->addError(
                new \Symfony\Component\Form\FormError(
                    'Cette adresse email est déjà utilisée.'
                )
            );
        }

        // Empêcher de retirer son propre rôle administrateur
        if (
            $this->getUser()?->getUserIdentifier()
                === $user->getUserIdentifier()
            && $nouveauRole !== 'ROLE_ADMIN'
        ) {
            $form->get('role')->addError(
                new \Symfony\Component\Form\FormError(
                    'Vous ne pouvez pas retirer votre propre rôle administrateur.'
                )
            );
        }

        // Vérifier les profils associés
        $etudiant = $entityManager
            ->getRepository(\App\Entity\Etudiant::class)
            ->findOneBy(['user' => $user]);

        $professeur = $entityManager
            ->getRepository(\App\Entity\Professeur::class)
            ->findOneBy(['user' => $user]);

        if (
            ($etudiant !== null && $nouveauRole !== 'ROLE_STUDENT')
            || ($professeur !== null && $nouveauRole !== 'ROLE_PROFESSOR')
        ) {
            $form->get('role')->addError(
                new \Symfony\Component\Form\FormError(
                    'Le rôle ne correspond pas au profil associé à ce compte.'
                )
            );
        }

        if ($form->isValid()) {
            $user->setEmail($email);
            $user->setRoles([$nouveauRole]);

            $entityManager->flush();

            $this->addFlash(
                'success',
                'Utilisateur modifié avec succès.'
            );

            return $this->redirectToRoute('app_user_index');
        }
    }

    return $this->render('user/edit.html.twig', [
        'form' => $form->createView(),
        'user' => $user,
    ]);
}

#[Route('/{id}/delete', name: 'app_user_delete', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
public function delete(
    Request $request,
    User $user,
    EntityManagerInterface $entityManager
): Response {
    // Interdire la suppression de son propre compte.
    if ($this->getUser()?->getUserIdentifier() === $user->getUserIdentifier()) {
        $this->addFlash(
            'danger',
            'Vous ne pouvez pas supprimer votre propre compte.'
        );

        return $this->redirectToRoute('app_user_index');
    }

    if (!$this->isCsrfTokenValid(
        'delete_user' . $user->getId(),
        $request->request->get('_token')
    )) {
        throw $this->createAccessDeniedException(
            'Jeton CSRF invalide.'
        );
    }

    // Vérifier si le compte est associé à un étudiant ou professeur.
    $etudiant = $entityManager->getRepository(\App\Entity\Etudiant::class)
        ->findOneBy(['user' => $user]);

    $professeur = $entityManager->getRepository(\App\Entity\Professeur::class)
        ->findOneBy(['user' => $user]);

    if ($etudiant !== null || $professeur !== null) {
        $this->addFlash(
            'warning',
            'Ce compte est associé à un étudiant ou un professeur. '
            . 'La suppression est bloquée pour préserver les données.'
        );

        return $this->redirectToRoute('app_user_index');
    }

    $entityManager->remove($user);
    $entityManager->flush();

    $this->addFlash(
        'success',
        'Utilisateur supprimé avec succès.'
    );

    return $this->redirectToRoute('app_user_index');
}

#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]

#[Route(
    '/{id}/reset-password',
    name: 'app_user_reset_password',
    methods: ['GET', 'POST']
)]
public function resetPassword(
    Request $request,
    User $user,
    UserPasswordHasherInterface $passwordHasher,
    EntityManagerInterface $entityManager
): Response {

    $form = $this->createFormBuilder()
        ->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'required' => true,
            'invalid_message' =>
                'Les deux mots de passe ne correspondent pas.',
            'first_options' => [
                'label' => 'Nouveau mot de passe',
                'attr' => [
                    'autocomplete' => 'new-password',
                ],
            ],
            'second_options' => [
                'label' => 'Confirmer le nouveau mot de passe',
                'attr' => [
                    'autocomplete' => 'new-password',
                ],
            ],
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Length(min: 12),
            ],
        ])
        ->getForm();

    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {

        $plainPassword = $form
            ->get('plainPassword')
            ->getData();

        $hashedPassword = $passwordHasher->hashPassword(
            $user,
            $plainPassword
        );

        $user->setPassword($hashedPassword);

        $entityManager->flush();

        $this->addFlash(
            'success',
            'Le mot de passe a été réinitialisé avec succès.'
        );

        return $this->redirectToRoute('app_user_index');
    }

    return $this->render(
        'user/reset_password.html.twig',
        [
            'form' => $form->createView(),
            'user' => $user,
        ]
    );
}


}