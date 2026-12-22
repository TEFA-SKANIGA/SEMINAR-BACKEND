<?php

namespace App\Console\Commands;

use Database\Seeders\DummySeeder;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Symfony\Component\Console\Input\InputOption;

class DbSeedCommand extends SeedCommand
{
    protected function getSeeder()
    {
        if ($this->option('dummy') || $this->option('dumy')) {
            return $this->laravel->make(DummySeeder::class)
                ->setContainer($this->laravel)
                ->setCommand($this);
        }

        return parent::getSeeder();
    }

    protected function getOptions()
    {
        return array_merge(parent::getOptions(), [
            ['dummy', null, InputOption::VALUE_NONE, 'Seed data default beserta seluruh data dummy di semua tabel'],
            ['dumy', null, InputOption::VALUE_NONE, 'Alias dari --dummy'],
        ]);
    }
}
