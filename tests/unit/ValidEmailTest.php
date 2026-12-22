<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

/** valid_email(): the e-mail check used when registering and editing accounts. */
final class ValidEmailTest extends UnitTestCase {
    public function testLongDomainEndingsAreAccepted(): void {
        $this->assertTrue(valid_email('a@example.photography'));
        $this->assertTrue(valid_email('a@example.museum'));
    }

    public function testOrdinaryAddressesAreAccepted(): void {
        $this->assertTrue(valid_email('a@example.com'));
        $this->assertTrue(valid_email('first.last+tag@example.co.uk'));
    }

    public function testOddCharactersInTheDomainAreRejected(): void {
        $this->assertFalse(valid_email('a@[example].com'));
        $this->assertFalse(valid_email('a@exa`mple.com'));
        $this->assertFalse(valid_email('a@exa^mple.com'));
        $this->assertFalse(valid_email('"<script>alert(1)</script>"@example.com'));
        $this->assertFalse(valid_email('a."<b>"@example.com'));
        $this->assertFalse(valid_email('a@[127.0.0.1]'));
    }

    public function testMissingPartsAreRejected(): void {
        $this->assertFalse(valid_email('example.com'));
        $this->assertFalse(valid_email('a@'));
        $this->assertFalse(valid_email('@example.com'));
        $this->assertFalse(valid_email(''));
    }
}
