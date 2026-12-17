<?php

namespace App\Http\Requests\Domain;

/**
 * Khách hoặc người dùng gọi API lời chào: khóa khách và khóa phiên trình duyệt đi trong header.
 *
 * X-Guest-Key: a random key the browser keeps (who a guest is, for the 24-hour rests); X-Assistant-Session: one
 * browser session (one greeting and three invitations each).
 */
class AssistantVisitorRequest extends DomainRequest
{
    private const KEY = '/^[A-Za-z0-9-]{16,64}$/';

    public function guestKey(): ?string
    {
        $key = (string) $this->header('X-Guest-Key', '');

        return preg_match(self::KEY, $key) ? $key : null;
    }

    public function sessionKey(): ?string
    {
        $key = (string) $this->header('X-Assistant-Session', '');

        return preg_match(self::KEY, $key) ? $key : null;
    }
}
