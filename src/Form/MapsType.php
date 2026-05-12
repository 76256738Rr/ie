<?php

namespace App\Form;

use Prodocente\Entity\Curso;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MapsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $estados=[];
        foreach ($options['estados'] as $value)
            $estados[$value['nombre']]=$value['nombre'];
        $tri = ['Sí' => '1', 'No' => '0'];
        $builder
            ->add('estado',ChoiceType::class,['placeholder'=>'Seleccione el estado','choices'=>$estados])
            ->add('municipio',ChoiceType::class,['required'=>false,'choices'=>[]])
            ->add('escuela', TextType::class, ['required'=>false,'attr' => ['class' => 'form-control','autocomplete'=>'off']])
            ->add('curso_prodocente', EntityType::class, [
                'class' => Curso::class,
                'em' => 'prodocente',
                'required' => false,
                'placeholder' => 'Indistinto',
                'label' => 'Curso (prodocente)',
                'choice_label' => 'nombre',
                'query_builder' => function (\Doctrine\ORM\EntityRepository $er) {
                    return $er->createQueryBuilder('c')
                        ->where('c.activo = :activo')
                        ->setParameter('activo', true)
                        ->orderBy('c.nombre', 'ASC');
                },
                'attr' => ['class' => 'form-control maps-curso-prodocente'],
            ])
            ->add('diag_numjequipocomputo', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Equipo de cómputo',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_numaulascomputo', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Aulas de cómputo',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_numerolaboratorios', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Laboratorios',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_aguapotable', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Agua potable',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_drenaje', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Drenaje',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_energiaelectrica', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Energía eléctrica',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_internet', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Internet',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
            ->add('diag_telefono', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Indistinto',
                'choices' => $tri,
                'label' => 'Teléfono',
                'attr' => ['class' => 'form-control maps-diag-filter'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([]);
        $resolver->setRequired(['estados']);
    }
}
