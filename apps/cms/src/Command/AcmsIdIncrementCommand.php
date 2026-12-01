<?php

namespace App\Command;

use App\Service\AcmsIdIncrementService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:acms-id',
    description: 'Счётчик acms-id (acms-id.increment.json в корне каталога vaults)'
)]
class AcmsIdIncrementCommand extends Command
{
    private AcmsIdIncrementService $acmsIdIncrementService;

    public function __construct(AcmsIdIncrementService $acmsIdIncrementService)
    {
        parent::__construct();
        $this->acmsIdIncrementService = $acmsIdIncrementService;
    }

    protected function configure(): void
    {
        $this
            ->addOption('next', null, InputOption::VALUE_NONE, 'Выдать следующий id и увеличить счётчик')
            ->addOption('json', null, InputOption::VALUE_NONE, 'JSON на stdout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asJson = $input->getOption('json') === true;
        $doNext = $input->getOption('next') === true;

        if ($doNext) {
            $id = $this->acmsIdIncrementService->allocateNextId();
            $state = $this->acmsIdIncrementService->readState();
            if ($asJson) {
                $payload = [
                    'allocated_id' => $id,
                    'next_id' => $state['next_id'],
                    'use_count' => $state['use_count'],
                    'updated_at' => $state['updated_at'],
                    'file' => $this->acmsIdIncrementService->getFilePath(),
                ];
                $output->writeln(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                return Command::SUCCESS;
            }

            $output->writeln((string) $id);
            $output->writeln('next_id=' . $state['next_id'] . ' use_count=' . $state['use_count']);

            return Command::SUCCESS;
        }

        $state = $this->acmsIdIncrementService->readState();
        if ($asJson) {
            $payload = $state;
            $payload['file'] = $this->acmsIdIncrementService->getFilePath();
            $output->writeln(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return Command::SUCCESS;
        }

        $output->writeln('file: ' . $this->acmsIdIncrementService->getFilePath());
        $output->writeln('next_id: ' . $state['next_id']);
        $output->writeln('use_count: ' . $state['use_count']);
        $output->writeln('updated_at: ' . $state['updated_at']);

        return Command::SUCCESS;
    }
}