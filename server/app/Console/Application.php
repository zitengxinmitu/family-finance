<?php

namespace App\Console;

use Illuminate\Console\Application as BaseArtisan;
use Illuminate\Console\Command;
use Symfony\Component\Console\Application as SymfonyApplication;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

/**
 * 兼容旧版 Laravel 11 与 Symfony Console 7.4：
 * Symfony 7.4 的 Application::has() 直接调用 addCommand()，
 * 旧版 Laravel 11 仅覆写 add()，导致懒加载命令未调用 setLaravel()。
 */
class Application extends BaseArtisan
{
    public function addCommand(SymfonyCommand|callable $command): ?SymfonyCommand
    {
        if ($command instanceof Command) {
            $command->setLaravel($this->laravel);
        }

        if (method_exists(SymfonyApplication::class, 'addCommand')) {
            return parent::addCommand($command);
        }

        return $command instanceof SymfonyCommand ? parent::add($command) : null;
    }
}
