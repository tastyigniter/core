<?php

declare(strict_types=1);

namespace Igniter\System\Helpers;

use Igniter\System\Mail\AnonymousTemplateMailable;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;

class MailHelper
{
    public function sendTemplate(string $view, array $vars, $callback = null)
    {
        return Mail::send(AnonymousTemplateMailable::create($view)->applyCallback($callback)->withSerializedData($vars));
    }

    public function queueTemplate(string $view, array $vars, $callback = null, ?Address $replyTo = null)
    {
        $mailable = AnonymousTemplateMailable::create($view)->applyCallback($callback)->withSerializedData($vars);
        if ($replyTo) {
            $mailable->replyTo($replyTo->getAddress(), $replyTo->getName() ?: null);
        }

        return Mail::queue($mailable);
    }
}
