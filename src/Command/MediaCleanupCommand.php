<?php

namespace App\Command;

use App\Service\MediaCleanupProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:media:cleanup',
    description: 'Processes pending S3 media cleanup jobs.',
)]
class MediaCleanupCommand extends Command
{
    public function __construct(
        private readonly MediaCleanupProcessor $processor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'limit',
            null,
            InputOption::VALUE_REQUIRED,
            'Maximum number of jobs to process in this run',
            '50'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = max(1, (int) $input->getOption('limit'));

        $result = $this->processor->processBatch($limit);

        $message = sprintf(
            'Processed %d media cleanup job(s); %d failed.',
            $result['processed'],
            $result['failed']
        );

        if ($result['failed'] > 0) {
            $io->error($message);

            return Command::FAILURE;
        }

        $io->success($message);

        return Command::SUCCESS;
    }
}
