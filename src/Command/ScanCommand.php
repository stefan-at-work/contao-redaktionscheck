<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Command;

use StefanAtWork\RedaktionscheckBundle\Scan\Scanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'redaktionscheck:scan', description: 'Checks all contents for accessibility issues and updates the dashboard.')]
final class ScanCommand extends Command
{
    public function __construct(private readonly Scanner $scanner)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->scanner->scan();

        $io = new SymfonyStyle($input, $output);

        if ($result->skipped) {
            $io->warning(\sprintf('%d records could not be checked completely, see the system log.', $result->skipped));
        }

        $io->success(\sprintf('%d findings in %d records on %d pages, news, events, FAQs and forms.', $result->findings, $result->items, $result->subjects));

        return Command::SUCCESS;
    }
}
