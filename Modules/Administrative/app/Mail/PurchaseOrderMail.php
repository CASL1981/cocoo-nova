<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Mail;

use App\Settings\CompanySettings;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Support\PurchaseOrderPdf;

/**
 * Correo de la orden de compra al proveedor, con el PDF del FO-400-28 adjunto. Se envía de inmediato (sin colas:
 * el hosting no tiene procesos en segundo plano) desde PurchaseOrderWorkflow::send().
 */
final class PurchaseOrderMail extends Mailable
{
    /** @param  PurchaseOrder  $order  Orden a enviar; pública para que la vista del correo la use. */
    public function __construct(public readonly PurchaseOrder $order) {}

    /** Asunto: "Orden de compra {número} · {razón social de la empresa}". */
    public function envelope(): Envelope
    {
        $company = app(CompanySettings::class);

        return new Envelope(subject: "Orden de compra {$this->order->displayNumber()} · {$company->legal_name}");
    }

    /** Cuerpo del correo (vista administrative::mail.purchase-order) con la orden y los Datos de la empresa. */
    public function content(): Content
    {
        return new Content(view: 'administrative::mail.purchase-order', with: [
            'order' => $this->order,
            'company' => app(CompanySettings::class),
        ]);
    }

    /**
     * Adjunta el PDF de la orden, generado en memoria al momento de enviar (no se guarda en disco).
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => PurchaseOrderPdf::render($this->order), PurchaseOrderPdf::fileName($this->order))->withMime('application/pdf'),
        ];
    }
}
