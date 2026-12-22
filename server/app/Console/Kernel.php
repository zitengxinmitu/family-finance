<?php

namespace App\Console;

use Illuminate\Foundation\Console\Kernel as BaseKernel;
use Symfony\Component\EventDispatcher\EventDispatcher;

class Kernel extends BaseKernel
{
    /**
     * 使用兼容版 Artisan 应用，确保命令实例始终注入 Laravel 容器。
     */
    protected function getArtisan()
    {
        if (is_null($this->artisan)) {
            $this->artisan = (new Application($this->app, $this->events, $this->app->version()))
                ->resolveCommands($this->commands)
                ->setContainerCommandLoader();

            if ($this->symfonyDispatcher instanceof EventDispatcher) {
                $this->artisan->setDispatcher($this->symfonyDispatcher);
                $this->artisan->setSignalsToDispatchEvent();
            }
        }

        return $this->artisan;
    }
}
