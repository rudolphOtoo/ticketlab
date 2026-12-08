<?php

declare(strict_types=1);

use App\Services\Sms\SmsSegmenter;

it('counts GSM-7 and Unicode SMS segments', function (): void {
    $gsm = SmsSegmenter::summarize(str_repeat('a', 160));
    expect($gsm['encoding'])->toBe('GSM-7')->and($gsm['segments'])->toBe(1);

    $gsmMulti = SmsSegmenter::summarize(str_repeat('a', 161));
    expect($gsmMulti['segments'])->toBe(2);

    $unicode = SmsSegmenter::summarize('Hello 😀');
    expect($unicode['encoding'])->toBe('Unicode')->and($unicode['segments'])->toBe(1);
});
