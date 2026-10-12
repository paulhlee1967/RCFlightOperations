<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/staff_ama_digest.php';

final class StaffAmaDigestTest extends TestCase
{
    public function test_week_key_is_iso_week(): void
    {
        $this->assertSame('2026-W41', staff_ama_digest_week_key(new DateTimeImmutable('2026-10-08')));
        $this->assertSame('2026-W53', staff_ama_digest_week_key(new DateTimeImmutable('2027-01-01')));
    }

    public function test_is_send_day_is_on_or_after_configured_weekday(): void
    {
        $pdo = $this->createMock(PDO::class);
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(['config_value' => '5']);
        $pdo->method('prepare')->willReturn($stmt);

        $wednesday = new DateTimeImmutable('2026-10-14');
        $friday    = new DateTimeImmutable('2026-10-16');

        $this->assertFalse(staff_ama_digest_is_send_day($pdo, $wednesday));
        $this->assertTrue(staff_ama_digest_is_send_day($pdo, $friday));
    }

    public function test_weekday_label(): void
    {
        $this->assertSame('Monday', staff_ama_digest_weekday_label(1));
        $this->assertSame('Friday', staff_ama_digest_weekday_label(5));
    }
}
