<?php

namespace App\Form;

use App\Entity\Etudiant;
use App\Entity\Groupe;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;


class EtudiantType extends AbstractType
{
    
public function buildForm(
    FormBuilderInterface $builder,
    array $options
): void {
    // Champs communs : création et modification
    $builder
    ->add('nom', TextType::class, [
        'label' => 'Nom',
    ])
    ->add('prenom', TextType::class, [
        'label' => 'Prénom',
    ])
    ->add('matricule', TextType::class, [
        'label' => 'Matricule',
    ])
    ->add('groupe', EntityType::class, [
        'class' => Groupe::class,
        'choice_label' => 'nom',
        'label' => 'Groupe',
        'placeholder' => 'Sélectionner un groupe',
        'required' => true,
    ]);

    // Champs disponibles uniquement lors de la création
    if (!$options['is_edit']) {
    $builder
        ->add('email', EmailType::class, [
            'label' => 'Adresse email',
            'mapped' => false,
            'required' => true,
        ])
        ->add('plainPassword', PasswordType::class, [
            'label' => 'Mot de passe initial',
            'mapped' => false,
            'required' => true,
        ]);
}
}


    public function configureOptions(OptionsResolver $resolver): void
{
    $resolver->setDefaults([
    'data_class' => Etudiant::class,
    'is_edit' => false,
]);
}
}