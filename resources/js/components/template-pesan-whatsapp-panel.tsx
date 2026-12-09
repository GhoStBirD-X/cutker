import { router, useForm } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronUp,
    FileCode2,
    Pencil,
    Plus,
    RotateCcw,
    Save,
    Sparkles,
} from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import TemplatePesanWhatsappController from '@/actions/App/Http/Controllers/WhatsApp/TemplatePesanWhatsappController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';

export type TemplatePlaceholder = {
    kode: string;
    keterangan: string;
    contoh: string;
};

export type TemplatePesanWhatsappItem = {
    kode: string;
    nama: string;
    penerima: string;
    deskripsi: string;
    isi_template: string;
    default_template: string;
    dikustomisasi: boolean;
    updated_at: string | null;
    diubah_oleh: string | null;
    placeholders: TemplatePlaceholder[];
};

function renderPratinjau(
    templateText: string,
    placeholders: TemplatePlaceholder[],
): string {
    let teks = templateText.replace(/\r\n|\r/g, '\n');

    for (const p of placeholders) {
        const token = `{${p.kode}}`;

        if (p.contoh === '' && p.kode.startsWith('baris_')) {
            teks = teks.replaceAll(`${token}\n`, '').replaceAll(token, '');
        } else {
            teks = teks.replaceAll(token, p.contoh);
        }
    }

    return teks.replace(/\n{3,}/g, '\n\n').trim();
}

/** Format *tebal* khas WhatsApp untuk pratinjau visual. */
function WhatsAppFormattedText({ text }: { text: string }) {
    const parts = text.split(/(\*[^*\n]+\*)/g);

    return (
        <>
            {parts.map((part, idx) => {
                if (part.startsWith('*') && part.endsWith('*') && part.length > 2) {
                    return (
                        <strong key={idx} className="font-semibold">
                            {part.slice(1, -1)}
                        </strong>
                    );
                }

                return <Fragment key={idx}>{part}</Fragment>;
            })}
        </>
    );
}

function TemplateCard({
    template,
    isOpen,
    onToggle,
}: {
    template: TemplatePesanWhatsappItem;
    isOpen: boolean;
    onToggle: () => void;
}) {
    const textareaRef = useRef<HTMLTextAreaElement | null>(null);
    const [resetting, setResetting] = useState(false);

    const form = useForm({
        isi_template: template.isi_template,
    });

    const [lastSavedTemplate, setLastSavedTemplate] = useState(
        template.isi_template,
    );

    if (template.isi_template !== lastSavedTemplate) {
        setLastSavedTemplate(template.isi_template);
        form.setData('isi_template', template.isi_template);
    }

    const adaPerubahan =
        form.data.isi_template.trim() !== template.isi_template.trim();

    const sisipkanPlaceholder = (kode: string) => {
        const token = `{${kode}}`;
        const el = textareaRef.current;

        if (!el) {
            form.setData('isi_template', `${form.data.isi_template}${token}`);

            return;
        }

        const start = el.selectionStart ?? form.data.isi_template.length;
        const end = el.selectionEnd ?? start;
        const next =
            form.data.isi_template.slice(0, start) +
            token +
            form.data.isi_template.slice(end);

        form.setData('isi_template', next);

        requestAnimationFrame(() => {
            el.focus();
            const pos = start + token.length;
            el.setSelectionRange(pos, pos);
        });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        form.put(TemplatePesanWhatsappController.update.url(template.kode), {
            preserveScroll: true,
        });
    };

    const resetKeBawaan = async () => {
        const ok = await konfirmasi({
            title: `Reset template "${template.nama}"?`,
            description:
                'Teks template kustom akan dihapus dan dikembalikan ke teks bawaan sistem.',
            confirmText: 'Reset ke Bawaan',
            destructive: true,
        });

        if (!ok) {
            return;
        }

        setResetting(true);
        router.delete(
            TemplatePesanWhatsappController.reset.url(template.kode),
            {
                preserveScroll: true,
                onFinish: () => setResetting(false),
            },
        );
    };

    const previewText = renderPratinjau(
        form.data.isi_template,
        template.placeholders,
    );

    return (
        <Card className="min-w-0 gap-0 overflow-hidden py-0">
            <button
                type="button"
                onClick={onToggle}
                className="flex w-full min-w-0 items-start justify-between gap-3 p-3.5 text-left transition-colors hover:bg-muted/30 sm:p-4"
            >
                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="font-semibold text-foreground">
                            {template.nama}
                        </span>
                        <Badge
                            variant={
                                template.dikustomisasi ? 'default' : 'secondary'
                            }
                            className="h-5 px-1.5 text-[10px]"
                        >
                            {template.dikustomisasi ? 'Kustom' : 'Bawaan'}
                        </Badge>
                        <Badge
                            variant="outline"
                            className="h-5 px-1.5 text-[10px] font-normal"
                        >
                            Ke: {template.penerima}
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {template.deskripsi}
                    </p>
                    {template.dikustomisasi && template.updated_at && (
                        <p className="text-[11px] text-muted-foreground/80">
                            Terakhir diubah {formatDateTime(template.updated_at)}
                            {template.diubah_oleh
                                ? ` oleh ${template.diubah_oleh}`
                                : ''}
                        </p>
                    )}
                </div>
                <span className="mt-0.5 inline-flex shrink-0 items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium text-muted-foreground">
                    {isOpen ? (
                        <>
                            Tutup
                            <ChevronUp className="size-3.5" />
                        </>
                    ) : (
                        <>
                            <Pencil className="size-3" />
                            Edit
                            <ChevronDown className="size-3.5" />
                        </>
                    )}
                </span>
            </button>

            {isOpen && (
                <CardContent className="border-t bg-muted/20 p-3.5 sm:p-4">
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            {/* Editor */}
                            <div className="min-w-0 space-y-3">
                                <div className="grid gap-1.5">
                                    <div className="flex items-center justify-between">
                                        <Label
                                            htmlFor={`tpl_${template.kode}`}
                                            className="text-xs font-semibold"
                                        >
                                            Isi Template Pesan
                                        </Label>
                                        <span className="text-[11px] text-muted-foreground tabular-nums">
                                            {form.data.isi_template.length}/4096
                                        </span>
                                    </div>
                                    <Textarea
                                        ref={textareaRef}
                                        id={`tpl_${template.kode}`}
                                        rows={9}
                                        value={form.data.isi_template}
                                        onChange={(e) =>
                                            form.setData(
                                                'isi_template',
                                                e.target.value,
                                            )
                                        }
                                        className="bg-background font-mono text-xs leading-relaxed"
                                    />
                                    <p className="text-[11px] text-muted-foreground">
                                        Gunakan tanda bintang{' '}
                                        <code>*teks*</code> untuk huruf tebal di
                                        WhatsApp.
                                    </p>
                                    <InputError
                                        message={form.errors.isi_template}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                        <FileCode2 className="size-3.5" />
                                        Variabel dinamis (ketuk untuk sisipkan):
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {template.placeholders.map((p) => (
                                            <button
                                                key={p.kode}
                                                type="button"
                                                title={p.keterangan}
                                                onClick={() =>
                                                    sisipkanPlaceholder(p.kode)
                                                }
                                                className="inline-flex items-center gap-1 rounded-md border bg-background px-2 py-1 font-mono text-[11px] transition-colors hover:border-primary hover:bg-primary/5"
                                            >
                                                <Plus className="size-2.5 text-primary" />
                                                {`{${p.kode}}`}
                                            </button>
                                        ))}
                                    </div>
                                    <div className="rounded-md border bg-background/70 p-2.5 text-[11px] text-muted-foreground">
                                        <ul className="space-y-1">
                                            {template.placeholders.map((p) => (
                                                <li
                                                    key={p.kode}
                                                    className="[overflow-wrap:anywhere]"
                                                >
                                                    <code className="font-semibold text-foreground">
                                                        {`{${p.kode}}`}
                                                    </code>{' '}
                                                    &mdash; {p.keterangan}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            {/* Live WhatsApp Preview */}
                            <div className="min-w-0 space-y-2">
                                <div className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                                    <Sparkles className="size-3.5 text-emerald-600" />
                                    Pratinjau di WhatsApp (data contoh)
                                </div>
                                <div className="rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-3.5 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                                    <div className="max-w-full rounded-lg rounded-tl-none border border-emerald-200/90 bg-white px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line [overflow-wrap:anywhere] text-foreground shadow-2xs dark:border-emerald-900 dark:bg-emerald-950/60">
                                        <WhatsAppFormattedText
                                            text={previewText}
                                        />
                                    </div>
                                    <div className="mt-1.5 text-right text-[10px] text-muted-foreground">
                                        Contoh tampilan pesan terkirim
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-col-reverse gap-2 border-t pt-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                {template.dikustomisasi && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={resetting || form.processing}
                                        onClick={resetKeBawaan}
                                        className="w-full gap-1.5 text-destructive hover:text-destructive sm:w-auto"
                                    >
                                        <RotateCcw className="size-3.5" />
                                        Reset ke Bawaan
                                    </Button>
                                )}
                            </div>
                            <div className="flex flex-col-reverse gap-2 sm:flex-row">
                                {adaPerubahan && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            form.setData(
                                                'isi_template',
                                                template.isi_template,
                                            )
                                        }
                                    >
                                        Batalkan Perubahan
                                    </Button>
                                )}
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={
                                        form.processing ||
                                        form.data.isi_template.trim() === '' ||
                                        !adaPerubahan
                                    }
                                    className={cn('gap-1.5')}
                                >
                                    <Save className="size-3.5" />
                                    Simpan Template
                                </Button>
                            </div>
                        </div>
                    </form>
                </CardContent>
            )}
        </Card>
    );
}

export function TemplatePesanWhatsappPanel({
    templates,
}: {
    templates: TemplatePesanWhatsappItem[];
}) {
    const [openKode, setOpenKode] = useState<string | null>(
        templates[0]?.kode ?? null,
    );

    return (
        <div className="space-y-3">
            <div className="rounded-lg border bg-muted/40 px-3.5 py-2.5 text-xs text-muted-foreground">
                Atur teks pesan WhatsApp otomatis untuk tiap kondisi/aksi di
                aplikasi. Perubahan template akan langsung dipakai untuk
                pengiriman notifikasi berikutnya tanpa memengaruhi pesan yang
                sudah terkirim.
            </div>

            {templates.map((template) => (
                <TemplateCard
                    key={template.kode}
                    template={template}
                    isOpen={openKode === template.kode}
                    onToggle={() =>
                        setOpenKode((prev) =>
                            prev === template.kode ? null : template.kode,
                        )
                    }
                />
            ))}
        </div>
    );
}
