<?php

namespace App\Console\Commands;

use App\Services\CopyrightAudioRestrictions;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class RestoreCopyrightAudio extends Command
{
    protected $signature = 'audio:copyright-restore {type : recording, submission, or asset} {id : Audio record ID} {reason : Restoration reason}';

    protected $description = 'Restore access to uploaded audio and record the reason';

    public function handle(CopyrightAudioRestrictions $restrictions): int
    {
        try {
            $audio = $restrictions->setBlocked($this->argument('type'), (int) $this->argument('id'), false, $this->argument('reason'));
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Restored '.$audio::class.' #'.$audio->getKey().'.');

        return self::SUCCESS;
    }
}
