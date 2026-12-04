<?php

namespace App\Services\Shipping;

use App\Actions\Assistant\RecordAssistantRequestAction;
use App\Actions\Shipping\ConfirmShippingDocumentAction;
use App\Actions\Shipping\DiscardShippingDocumentFileAction;
use App\Actions\Shipping\RecordShippingDocumentExtractionAction;
use App\Actions\Shipping\RejectShippingDocumentAction;
use App\Actions\Shipping\RunShippingDocumentExtractionAction;
use App\Actions\Shipping\StoreShippingDocumentFileAction;
use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\Assistant\AssistantRequestStatus;
use App\Exceptions\Domain\AssistantException;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\ShippingDocumentExtraction;
use App\Services\Assistant\AssistantConsentService;
use App\Support\Assistant\NumberGuard;
use App\Support\Assistant\TurnUsage;
use App\Support\Coa\CoaDocumentText;
use App\Support\Coa\DocumentTextReader;
use App\Support\Shipping\ShippingDocumentChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * The single write path of shipping-document readings (P-12). `extract` stores the file, has the model read it (the same pipeline as the COA),
 * checks every field in code and records the DRAFT (no shipment exists yet); `confirm` and `reject` are the human decision, the only way the
 * reading becomes a shipment. The model never writes confirmed data and never computes: the landed cost of the confirmed shipment is the engine's.
 */
final class ShippingDocumentService
{
    /** The name this surface carries in the disclosure log. */
    public const DISCLOSURE_SURFACE = 'shipping_document_upload';

    private const CATEGORIES = [AssistantDataCategory::SupplierDocument];

    public function __construct(
        private readonly StoreShippingDocumentFileAction $storeFile,
        private readonly DiscardShippingDocumentFileAction $discardFile,
        private readonly RunShippingDocumentExtractionAction $runExtraction,
        private readonly RecordShippingDocumentExtractionAction $recordExtraction,
        private readonly ConfirmShippingDocumentAction $confirmExtraction,
        private readonly RejectShippingDocumentAction $rejectExtraction,
        private readonly RecordAssistantRequestAction $recordRequest,
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly DocumentTextReader $textReader,
        private readonly ShippingDocumentChecker $checker,
        private readonly NumberGuard $guard,
        private readonly AssistantConsentService $consent,
    ) {}

    /**
     * @param  string|null  $consentKey  The browser session whose consent covers sending a supplier document to the provider (P-10).
     *
     * @throws BusinessRuleViolationException When there is no consent, the file cannot be read, the provider fails or its answer is not usable (nothing is kept then).
     */
    public function extract(UploadedFile $upload, ?int $userId = null, ?string $consentKey = null): ShippingDocumentExtraction
    {
        // P-10: an invoice or bill of lading is the supplier's document (with prices); it reaches the provider only with the session's consent. Checked before anything is stored.
        $this->consent->authorize($consentKey, self::DISCLOSURE_SURFACE, self::CATEGORIES);

        $file = ($this->storeFile)($upload);
        $usage = new TurnUsage;
        $started = hrtime(true);
        $tenantId = ($this->ensureDefaultTenant)()->getKey();

        try {
            $document = CoaDocumentText::of($this->textReader->read(Storage::disk((string) config('shipping_documents.disk'))->path($file['path']), $file['mime']), $this->guard);
            // The file leaves for the provider here: log it whatever the provider answers.
            $this->consent->disclosed($consentKey, self::DISCLOSURE_SURFACE, self::CATEGORIES);
            $answer = ($this->runExtraction)($file['path'], $file['mime'], $usage);
            $checked = $this->checker->check($answer, $document);

            $extraction = ($this->recordExtraction)($tenantId, $file, [
                'document_kind' => $answer['documentKind'],
                'text_check' => $document->checked() ? 'verified' : 'unverified',
                'model' => (string) config('assistant.model'),
                'input_tokens' => $usage->inputTokens,
                'output_tokens' => $usage->outputTokens,
                'draft' => $checked['draft'],
                'missing' => $checked['missing'],
                'raw_answer' => $answer,
            ], $userId);
        } catch (BusinessRuleViolationException $exception) {
            ($this->discardFile)($file['path']);
            $this->recordUsage(AssistantRequestStatus::Failed, $usage, $started, $userId, $tenantId, $exception instanceof AssistantException ? $exception->reason : 'shipping_document_unusable');

            throw $exception;
        }

        $this->recordUsage(AssistantRequestStatus::Answered, $usage, $started, $userId, $tenantId);

        return $extraction;
    }

    /**
     * @param  array{reference: string, supplier_name: string|null, supplier_ref: string|null, shipment_date: string, currency: string, confidence: string}  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     */
    public function confirm(ShippingDocumentExtraction $extraction, array $header, array $lines, array $charges, ?int $userId): string
    {
        return (string) ($this->confirmExtraction)($extraction, $header, $lines, $charges, $userId)->shipment_id;
    }

    public function reject(ShippingDocumentExtraction $extraction, string $reason, ?int $userId): void
    {
        ($this->rejectExtraction)($extraction, $reason, $userId);
    }

    private function recordUsage(AssistantRequestStatus $status, TurnUsage $usage, int $started, ?int $userId, ?string $tenantId, ?string $errorCode = null): void
    {
        $record = ($this->recordRequest)($status, $usage, intdiv(hrtime(true) - $started, 1_000_000), $userId, $tenantId, $errorCode);

        Log::info('shipping_document.extraction', ['request_id' => $record->getKey(), 'status' => $status->value, 'error' => $errorCode, 'input_tokens' => $usage->inputTokens, 'output_tokens' => $usage->outputTokens]);
    }
}
