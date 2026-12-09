<?php

namespace App\Filament\Admin\Resources\MemoResource\Pages;

use App\Filament\Admin\Resources\MemoResource;
use App\Filament\Admin\Support\HasHeaderBackAction;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMemo extends EditRecord
{
    use HasHeaderBackAction;

    protected static string $resource = MemoResource::class;

    protected static ?string $title = 'Ubah Memo';

    protected function getHeaderActions(): array
    {
        return [
            $this->backHeaderAction(),
            Actions\DeleteAction::make('delete')
                ->label('Hapus')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn () => MemoResource::canDelete($this->getRecord()))
                ->requiresConfirmation()
                ->modalIcon('heroicon-o-exclamation-triangle')
                ->modalHeading(fn (): string => $this->getRecord()->status === 'approved'
                    ? 'Hapus Memo yang Sudah Disetujui?'
                    : 'Hapus Dokumen Memo?')
                ->modalDescription(fn (): string => $this->getRecord()->status === 'approved'
                    ? 'Memo ini telah disetujui (Approved). Menghapus Memo ini akan otomatis menghapus SPPD, Biaya SPPD, dan Reimbursement terkait. Wajib sertakan alasan penghapusan di bawah ini.'
                    : 'Menghapus Memo ini akan otomatis menghapus form pengajuan dan biaya SPPD terkait (jika ada). Wajib sertakan alasan penghapusan di bawah ini.')
                ->modalSubmitActionLabel('Ya, Hapus')
                ->form([
                    \Filament\Forms\Components\Textarea::make('deletion_reason')
                        ->label('Alasan Penghapusan Memo')
                        ->placeholder('Wajib diisi: Jelaskan alasan penghapusan Memo ini (minimal 5 karakter)...')
                        ->required()
                        ->minLength(5)
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    /** @var \App\Models\Memo $record */
                    $record = $this->getRecord();
                    $wasApproved = $record->status === 'approved';
                    $record->deleteWithAudit(auth()->user(), $data['deletion_reason'] ?? null);

                    \Filament\Notifications\Notification::make()
                        ->title($wasApproved ? 'Memo yang sudah disetujui berhasil dihapus ' : 'Memo berhasil dihapus')
                            ->body('Dokumen Memo beserta SPPD, Biaya SPPD, dan Reimbursement terkait telah dihapus.')
                        ->warning()
                        ->send();

                    $this->redirect(MemoResource::getUrl('index'));
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->label('Simpan')
                ->icon('heroicon-o-check'),
            $this->getCancelFormAction()
                ->label('Batal')
                ->icon('heroicon-o-arrow-left'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
