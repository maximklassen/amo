<?php

declare(strict_types=1);

namespace Tests\Http;

final class RulesTest extends ApiTestCase
{
    public function testAcceptRulesSetsDateOnce(): void
    {
        $token = $this->loginAs('paechter', 'anna@example.de');

        self::assertNull($this->call('GET', '/api/auth/me')[1]['response']['user']['rules_accepted_at']);

        [$status, $body] = $this->call('POST', '/api/auth/regeln', null, $token);
        self::assertSame(200, $status);
        $accepted = $body['response']['user']['rules_accepted_at'];
        self::assertNotNull($accepted);

        $this->db->execute("UPDATE users SET rules_accepted_at = '2020-01-01 00:00:00'");
        $this->call('POST', '/api/auth/regeln', null, $token);
        self::assertSame('2020-01-01 00:00:00', $this->call('GET', '/api/auth/me')[1]['response']['user']['rules_accepted_at']);
    }

    public function testGuestCannotAccept(): void
    {
        self::assertSame(401, $this->call('POST', '/api/auth/regeln', null, $this->csrfToken())[0]);
    }
}
