<?php

namespace Tests\Includes;

use PHPUnit\Framework\TestCase;
use Tests\TestDb;

require_once __DIR__ . '/../../includes/functions.php';

/** The Executive Dashboard summary feed's figures (api/imis_summary.php). */
class ImisSummaryTest extends TestCase
{
    protected function setUp(): void
    {
        TestDb::resetSchema();
        $pdo = TestDb::pdo();
        $pdo->exec("INSERT INTO schools (school_name, status) VALUES ('ABC University', 'active'), ('XYZ College', 'disabled')");
        $pdo->exec("INSERT INTO users (name, username, email, password, role) VALUES ('Admin', 'admin', 'a@a.com', 'x', 'administrator')");
        $pdo->exec(
            "INSERT INTO latin_honor_uploads (school_id, school_year, original_filename, stored_filename, file_path, file_size, file_hash, uploaded_by, upload_number)
             VALUES (1, '2026', 'abc-2026.pdf', 'ABC_UNIVERSITY_2026_1.PDF', '/x/abc-2026.pdf', 10, SHA2('abc2026', 256), 1, 1)"
        );
    }

    private function graduate(string $honor, int $year): int
    {
        TestDb::pdo()->prepare(
            "INSERT INTO latin_honor_graduates (upload_id, school_id, graduate_name, course, latin_honor, graduation_year)
             VALUES (1, 1, 'Juan Dela Cruz', 'BSIT', :honor, :year)"
        )->execute(['honor' => $honor, 'year' => $year]);

        return (int) TestDb::pdo()->lastInsertId();
    }

    private function application(int $graduateId, string $applicationDate, ?string $approvedAt): void
    {
        TestDb::pdo()->prepare(
            'INSERT INTO graduate_applications (graduate_id, applied_by, application_date, approved_at, approved_by) VALUES (?, 1, ?, ?, ?)'
        )->execute([$graduateId, $applicationDate, $approvedAt, $approvedAt === null ? null : 1]);
    }

    public function testTheFeedCountsRecordsApplicationsAndSchools(): void
    {
        $thisYear = (int) date('Y');

        $g1 = $this->graduate('CUM LAUDE', $thisYear);
        $g2 = $this->graduate('CUM LAUDE', $thisYear);
        $g3 = $this->graduate('MAGNA CUM LAUDE', $thisYear - 1);

        // Filed this year and still awaiting review.
        $this->application($g1, date('Y') . '-01-15', null);
        // Filed this year and already approved.
        $this->application($g2, date('Y') . '-02-01', date('Y') . '-02-10');
        // Filed last year: must not count toward this year's figure.
        $this->application($g3, ($thisYear - 1) . '-06-01', null);

        $metrics = get_imis_summary(TestDb::pdo());
        $byKey = [];
        foreach ($metrics as $metric) {
            $byKey[$metric['key']] = $metric;
        }

        $this->assertSame(3, $byKey['graduates.total']['value']);
        $breakdown = [];
        foreach ($byKey['graduates.total']['breakdown'] as $row) {
            $breakdown[$row['label']] = $row['value'];
        }
        $this->assertSame(['CUM LAUDE' => 2, 'MAGNA CUM LAUDE' => 1, 'SUMMA CUM LAUDE' => 0], $breakdown);

        // g1 (unapproved) + g3 (unapproved, filed last year) are both still pending.
        $this->assertSame(2, $byKey['applications.pending']['value']);
        $this->assertSame(2, $byKey['applications.filed_year']['value']);
        $this->assertSame((string) $thisYear, $byKey['applications.filed_year']['period']);
        $this->assertSame(1, $byKey['schools.active']['value']);
    }
}
