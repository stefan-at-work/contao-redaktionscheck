<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle;

use StefanAtWork\RedaktionscheckBundle\Check\CheckInterface;
use StefanAtWork\RedaktionscheckBundle\Content\Color;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaderInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class RedaktionscheckBundle extends AbstractBundle
{
    public const MODULE = 'redaktionscheck';

    protected string $extensionAlias = 'redaktionscheck';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('vague_link_texts')
                    ->info('Additional link texts that say nothing about the target.')
                    ->scalarPrototype()->end()
                ->end()
                ->integerNode('max_alt_length')
                    ->info('Alternative texts longer than this are reported for review.')
                    ->defaultValue(150)
                    ->min(1)
                ->end()
                ->scalarNode('background_color')
                    ->info('The background of the website. It is used to calculate the contrast of coloured texts.')
                    ->defaultValue('#ffffff')
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || !Color::parse($value))
                        ->thenInvalid('%s is not a color.')
                    ->end()
                ->end()
                ->integerNode('min_font_size')
                    ->info('Smaller texts are reported for review, in pixels.')
                    ->defaultValue(12)
                    ->min(1)
                ->end()
                ->integerNode('max_measured_pages')
                    ->info('The number of finished pages that are measured in the browser.')
                    ->defaultValue(50)
                    ->min(1)
                    ->max(200)
                ->end()
            ->end()
        ;
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('redaktionscheck.vague_link_texts', $config['vague_link_texts']);
        $builder->setParameter('redaktionscheck.max_alt_length', $config['max_alt_length']);
        $builder->setParameter('redaktionscheck.background_color', $config['background_color']);
        $builder->setParameter('redaktionscheck.min_font_size', $config['min_font_size']);
        $builder->setParameter('redaktionscheck.max_measured_pages', $config['max_measured_pages']);

        $builder->registerForAutoconfiguration(CheckInterface::class)->addTag('redaktionscheck.check');
        $builder->registerForAutoconfiguration(ElementReaderInterface::class)->addTag('redaktionscheck.element_reader');

        $container->import('../config/services.yaml');
    }
}
