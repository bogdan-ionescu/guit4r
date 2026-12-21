<?php

namespace App\Console\Commands;

use App\Services\CopyrightAudioRestrictions;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class BlockCopyrightAudio extends Command
{
    protected $signature = 'audio:copyright-block {type : recording, submission, or asset} {id : Audio record ID} {reason : Copyright restriction reason}';

    protected $description = 'Block access to uploaded audio and record the reason';

    public function handle(CopyrightAudioRestrictions $restrictions): int
    {
        try {
            $audio = $restrictions->setBlocked($this->argument('type'), (int) $this->argument('id'), true, $this->argument('reason'));
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Blocked '.$audio::class.' #'.$audio->getKey().'.');

        return self::SUCCESS;
    }
}
