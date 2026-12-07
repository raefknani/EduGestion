<?php

namespace App\Form;

use App\Entity\Professeur;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProfesseurType extends AbstractType
{
    public function __construct(
        private UserRepository $userRepository
    ) {
    }

    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        // Récupérer les comptes ayant le rôle PROFESSEUR
        $utilisateursProfesseurs = array_values(
            array_filter(
                $this->userRepository->findAll(),
                function (User $user): bool {
                    return in_array(
                        'ROLE_PROFESSOR',
                        $user->getRoles(),
                        true
                    );
                }
            )
        );

        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => [
                    'placeholder' => 'Exemple : Ben Ali',
                    'class' => 'form-control',
                ],
            ])

            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'attr' => [
                    'placeholder' => 'Exemple : Ahmed',
                    'class' => 'form-control',
                ],
            ])

            ->add('matricule', TextType::class, [
                'label' => 'Matricule',
                'attr' => [
                    'placeholder' => 'Exemple : PROF001',
                    'class' => 'form-control',
                ],
            ])

                ->add('user', EntityType::class, [
        'class' => User::class,
        'choice_label' => 'email',
        'label' => 'Compte utilisateur',
        'placeholder' => 'Sélectionner un utilisateur',
        'required' => false,
    ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => Professeur::class,
        ]);
    }
}