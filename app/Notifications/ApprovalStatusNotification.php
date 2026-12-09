<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class ApprovalStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @param  array<string, string>  $details
     */
    public function __construct(
        public string $event,
        public string $documentTypeLabel,
        public string $documentTitle,
        public string $requesterName,
        public ?string $notes = null,
        public ?string $actionUrl = null,
        public array $details = [],
        public ?string $secondaryActionText = null,
        public ?string $secondaryActionUrl = null,
    ) {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = $notifiable->name ?? 'Rekan Kerja';
        $agendaName = $this->details['Agenda'] ?? null;
        $titleSuffix = (in_array($this->documentTypeLabel, ['Memo', 'SPPD'], true) && filled($agendaName))
            ? " - {$agendaName}"
            : (filled($this->documentTitle) ? " - {$this->documentTitle}" : '');
        $docPhrase = filled($this->documentTitle)
            ? "{$this->documentTypeLabel} **{$this->documentTitle}**"
            : $this->documentTypeLabel;

        if ($this->event === 'approved') {
            $sppdEmpName = $this->details['Nama Pegawai'] ?? null;
            $approvedIntro = match (true) {
                $this->documentTypeLabel === 'Memo' && filled($agendaName) => "Dengan hormat, kami informasikan bahwa pengajuan Memo untuk agenda **{$agendaName}** telah **DISETUJUI**.",
                $this->documentTypeLabel === 'SPPD' && filled($agendaName) && filled($sppdEmpName) => "Dengan hormat, kami informasikan bahwa formulir SPPD untuk agenda **{$agendaName}** atas nama **{$sppdEmpName}** telah **DISETUJUI** oleh Manajer.",
                $this->documentTypeLabel === 'SPPD' && filled($agendaName) => "Dengan hormat, kami informasikan bahwa formulir SPPD untuk agenda **{$agendaName}** telah **DISETUJUI** oleh Manajer.",
                $this->documentTypeLabel === 'SPPD' && filled($sppdEmpName) => "Dengan hormat, kami informasikan bahwa formulir SPPD untuk pegawai **{$sppdEmpName}** telah **DISETUJUI** oleh Manajer.",
                default => "Dengan hormat, kami informasikan bahwa pengajuan {$docPhrase} telah **DISETUJUI**.",
            };

            $mail = (new MailMessage)
                ->subject("[MOTIVA] Pemberitahuan Persetujuan {$this->documentTypeLabel}{$titleSuffix}")
                ->greeting("Yth. {$recipientName},")
                ->line($approvedIntro);

            $this->appendDetails($mail);

            if (filled($this->notes)) {
                $mail->line("**Catatan Penyetuju:** {$this->notes}");
            }

            if ($this->documentTypeLabel === 'Memo') {
                $mail->line('Mohon segera melengkapi formulir SPPD bagi pegawai yang ditugaskan.');
            } elseif ($this->documentTypeLabel === 'SPPD') {
                $mail->line('Selanjutnya mohon segera menyesuaikan biaya perjalanan dinas untuk pegawai yang bersangkutan.');
            }

            if (filled($this->actionUrl)) {
                $mail->action('Lihat Dokumen', $this->actionUrl);
            }

            if (filled($this->secondaryActionText) && filled($this->secondaryActionUrl)) {
                $safeText = e($this->secondaryActionText);
                $safeUrl = e($this->secondaryActionUrl);
                $mail->line(new HtmlString(
                    '<table class="action" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">'
                    . '<tr><td align="center">'
                    . '<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">'
                    . '<tr><td align="center">'
                    . '<table border="0" cellpadding="0" cellspacing="0" role="presentation">'
                    . '<tr><td>'
                    . "<a href=\"{$safeUrl}\" class=\"button button-success\" target=\"_blank\" rel=\"noopener\">{$safeText}</a>"
                    . '</td></tr>'
                    . '</table>'
                    . '</td></tr>'
                    . '</table>'
                    . '</td></tr>'
                    . '</table>'
                ));
            }

            return $mail
                ->line('Demikian pemberitahuan ini kami sampaikan. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.')
                ->salutation("Hormat kami,\nMOTIVA");
        }

        if ($this->event === 'cost_approval_requested') {
            $agenda = $this->details['Agenda'] ?? $this->documentTitle;
            $subjectSuffix = filled($agenda) ? " - {$agenda}" : '';

            $mail = (new MailMessage)
                ->subject("[MOTIVA] Persetujuan Biaya Perjalanan Dinas (SPPD){$subjectSuffix}")
                ->greeting("Yth. {$recipientName},")
                ->line('Dengan hormat, rincian Biaya Perjalanan Dinas (SPPD) untuk penugasan Anda telah dilengkapi dan diajukan. Mohon untuk meninjau serta menyetujui rincian biaya SPPD tersebut.');

            $this->appendDetails($mail);

            if (filled($this->actionUrl)) {
                $mail->action('Setujui Biaya SPPD', $this->actionUrl);
            }

            return $mail
                ->line('Silakan masuk ke sistem MOTIVA dan klik tombol di atas untuk menyetujui serta menandatangani rincian biaya SPPD Anda.')
                ->salutation("Hormat kami,\nMOTIVA");
        }

        if ($this->event === 'assigned') {
            $agenda = $this->details['Agenda'] ?? $this->documentTitle;
            $subjectSuffix = filled($agenda) ? " - {$agenda}" : '';

            $mail = (new MailMessage)
                ->subject("[MOTIVA] Pemberitahuan Penugasan{$subjectSuffix}")
                ->greeting("Yth. {$recipientName},")
                ->line('Dengan hormat, kami informasikan bahwa Anda ditugaskan untuk melaksanakan perjalanan dinas sesuai rincian berikut:');

            $this->appendDetails($mail);

            if (filled($this->actionUrl)) {
                $mail->action('Lihat Detail Dokumen', $this->actionUrl);
            }

            return $mail
                ->line('Mohon untuk mempersiapkan pelaksanaan tugas sesuai jadwal dan ketentuan yang berlaku.')
                ->salutation("Hormat kami,\nMOTIVA");
        }

        if ($this->event === 'rejected') {
            $rejectedIntro = ($this->documentTypeLabel === 'SPPD' && filled($agendaName))
                ? "Dengan hormat, kami informasikan bahwa pengajuan SPPD untuk agenda **{$agendaName}** **DITOLAK**."
                : "Dengan hormat, kami informasikan bahwa pengajuan {$docPhrase} **DITOLAK**.";

            $mail = (new MailMessage)
                ->error()
                ->subject("[MOTIVA] Pemberitahuan Penolakan {$this->documentTypeLabel}{$titleSuffix}")
                ->greeting("Yth. {$recipientName},")
                ->line($rejectedIntro);

            $this->appendDetails($mail);

            if (filled($this->notes)) {
                $mail->line("**Alasan Penolakan:** {$this->notes}");
            }

            if (filled($this->actionUrl)) {
                $mail->action('Tinjau Pengajuan', $this->actionUrl);
            }

            return $mail
                ->line('Mohon untuk melakukan peninjauan dan perbaikan sesuai catatan di atas sebelum mengajukan kembali.')
                ->salutation("Hormat kami,\nMOTIVA");
        }

        $submittedIntro = ($this->documentTypeLabel === 'SPPD' && filled($agendaName))
            ? "Dengan hormat, bersama ini kami sampaikan terdapat pengajuan SPPD untuk agenda **{$agendaName}** yang memerlukan peninjauan dan persetujuan Anda."
            : "Dengan hormat, bersama ini kami sampaikan terdapat pengajuan {$this->documentTypeLabel} yang memerlukan peninjauan dan persetujuan Anda.";

        $mail = (new MailMessage)
            ->subject("[MOTIVA] Permohonan Persetujuan {$this->documentTypeLabel}{$titleSuffix}")
            ->greeting("Yth. {$recipientName},")
            ->line($submittedIntro)
            ->line("**Pemohon / Pengaju:** {$this->requesterName}");

        $this->appendDetails($mail);

        if (filled($this->actionUrl)) {
            $mail->action('Tinjau & Proses Persetujuan', $this->actionUrl);
        }

        return $mail
            ->line('Atas perhatian dan persetujuannya, kami ucapkan terima kasih.')
            ->salutation("Hormat kami,\nMOTIVA");
    }

    protected function appendDetails(MailMessage $mail): void
    {
        $mail->line("**Jenis Dokumen:** {$this->documentTypeLabel}");

        if (filled($this->documentTitle)) {
            $mail->line("**Nomor Dokumen:** {$this->documentTitle}");
        }

        foreach ($this->details as $label => $value) {
            if (filled($value)) {
                $mail->line("**{$label}:** {$value}");
            }
        }
    }
}
