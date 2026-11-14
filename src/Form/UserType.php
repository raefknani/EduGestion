<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class UserType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder

            ->add('email', EmailType::class, [
                'label' => 'Adresse email',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Email(),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'exemple@universite.tn',
                ],
            ])

            ->add('role', ChoiceType::class, [
                'label' => 'Rôle utilisateur',
                'mapped' => false,
                'placeholder' => 'Choisir un rôle',
                'choices' => [
                    'Étudiant' => 'ROLE_STUDENT',
                    'Professeur' => 'ROLE_PROFESSOR',
                ],
                'constraints' => [
                    new Assert\NotBlank(),
                ],
                'attr' => [
                    'class' => 'form-select',
                ],
            ])

            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe initial',
                'mapped' => false,
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 12),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Minimum 12 caractères',
                    'autocomplete' => 'new-password',
                ],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}