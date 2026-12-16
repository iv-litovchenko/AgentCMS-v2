<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class VaultFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $statusChoices = [];
        if (isset($options['status_choices']) && is_array($options['status_choices'])) {
            $statusChoices = $options['status_choices'];
        }

        $builder
            ->add('status', ChoiceType::class, [
                'label' => 'Статус',
                'choices' => $statusChoices,
            ])
            ->add('name', TextType::class, [
                'label' => 'Название',
                'empty_data' => '',
                'constraints' => [new NotBlank()],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'empty_data' => '',
                'attr' => ['rows' => 3],
            ])
            ->add('sort_order', IntegerType::class, [
                'label' => 'Сортировка',
                'empty_data' => '0',
            ])
            ->add('slug', TextType::class, [
                'label' => 'Ключ',
                'required' => false,
                'empty_data' => '',
                'constraints' => [
                    new Regex([
                        'pattern' => '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                        'message' => 'Только a-z, 0-9 и дефис (например demo-main или ws--my-vault).',
                    ]),
                ],
            ])
            ->add('location', ChoiceType::class, [
                'label' => 'Размещение',
                'empty_data' => 'local',
                'choices' => [
                    'Локально' => 'local',
                    'Сервер' => 'server',
                ],
            ])
            ->add('access', ChoiceType::class, [
                'label' => 'Тип доступа',
                'empty_data' => 'private',
                'choices' => [
                    'Публичное хранилище' => 'public',
                    'Приватное хранилище' => 'private',
                ],
                'expanded' => true,
                'multiple' => false,
                'disabled' => true,
            ])
            ->add('previewUpload', FileType::class, [
                'label' => 'Превью',
                'required' => false,
                'mapped' => true,
                'constraints' => [
                    new File([
                        'maxSize' => '5M',
                        'mimeTypes' => [
                            'image/jpeg',
                            'image/png',
                            'image/gif',
                            'image/webp',
                        ],
                        'mimeTypesMessage' => 'Загрузите изображение JPEG, PNG, GIF или WebP.',
                    ]),
                ],
            ])
            ->add('save', SubmitType::class, [
                'label' => $options['submit_label'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VaultData::class,
            'submit_label' => 'Сохранить',
            'status_choices' => [],
        ]);

        $resolver->setAllowedTypes('submit_label', 'string');
        $resolver->setAllowedTypes('status_choices', 'array');
    }
}
