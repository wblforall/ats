<?php

namespace App\Database\Migrations;

use App\Database\Seeds\InterviewNoticeTemplates;
use CodeIgniter\Database\Migration;

/**
 * Status email `held` (menunggu ditinjau HR; tidak ikut dikirim cron), penanda
 * pengingat per jadwal, dan template pemberitahuan interview.
 */
class EmailReviewAndInterviewNotices extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE email_outbox MODIFY status ENUM('queued','sent','failed','held') NOT NULL DEFAULT 'queued'");
        $this->forge->addColumn('interviews', [
            'reminded_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'invited_at'],
        ]);

        $now = date('Y-m-d H:i:s');
        foreach (InterviewNoticeTemplates::all() as [$code, $name, $subject, $body, $desc]) {
            $this->db->table('email_templates')->ignore(true)->insert([
                'code' => $code, 'name' => $name, 'subject' => $subject, 'body' => $body, 'description' => $desc,
                'auto_send' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $this->db->table('email_templates')->whereIn('code', array_column(InterviewNoticeTemplates::all(), 0))->delete();
        $this->forge->dropColumn('interviews', 'reminded_at');
        /* Yang belum ditinjau tidak boleh berubah jadi antrean lalu terkirim. */
        $this->db->table('email_outbox')->where('status', 'held')->delete();
        $this->db->query("ALTER TABLE email_outbox MODIFY status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued'");
    }
}
