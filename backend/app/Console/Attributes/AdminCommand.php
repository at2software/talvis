<?php

namespace App\Console\Attributes;

use App\Enums\CommandGroup;
use App\Enums\CommandRun;
use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class AdminCommand {
    public function __construct(public CommandGroup $group, public CommandRun $run = CommandRun::Never) {}
}
