<?php

declare(strict_types=1);

namespace App\Nutrition\UI\Cli;

use App\Nutrition\Application\ImportMeals\ImportMeals;
use App\Nutrition\Application\ImportMeals\ImportRefused;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import-meals',
    description: 'Fill a database with no Foods or Meals from a fixture file; all or nothing',
)]
final class ImportMealsCommand
{
    public function __construct(
        private readonly ImportMeals $importMeals,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The fixture file, e.g. data/meals.json')]
        string $file,
    ): int {
        $json = is_file($file) ? file_get_contents($file) : false;
        if (false === $json) {
            $io->error(\sprintf('Cannot read %s.', $file));

            return Command::FAILURE;
        }

        try {
            $imported = ($this->importMeals)(json_decode($json, true, flags: \JSON_THROW_ON_ERROR));
        } catch (\JsonException $exception) {
            $io->error(\sprintf('%s is not valid JSON: %s', $file, $exception->getMessage()));

            return Command::FAILURE;
        } catch (ImportRefused $refusal) {
            $io->error('Nothing was imported. ' . $refusal->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Imported %d Foods and %d Meals.', $imported['foods'], $imported['meals']));

        return Command::SUCCESS;
    }
}
