<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The screens of the reference data (one tab each): the imported datasets, the quality reports of the imports, the run history, the watch over the publishers' announcement pages and the licence register. */
enum ReferenceView: string
{
    use HasOptions;

    case Cosing = 'cosing';
    case Ifra = 'ifra';
    case Categories = 'categories';
    case Codex = 'codex';
    case Did = 'did';
    case Frame = 'frame';
    case Obf = 'obf';
    case Pubchem = 'pubchem';
    case Soap = 'soap';
    case Quality = 'quality';
    case Runs = 'runs';
    case Watch = 'watch';
    case Licences = 'licences';

    /** @return list<ReferenceDataset> The imports that feed this screen. */
    public function datasets(): array
    {
        return match ($this) {
            self::Cosing => [ReferenceDataset::CosingAnnexII, ReferenceDataset::CosingAnnexIII, ReferenceDataset::CosingAnnexIV, ReferenceDataset::CosingAnnexV, ReferenceDataset::CosingAnnexVI],
            self::Ifra => [ReferenceDataset::IfraStandards],
            self::Categories => [ReferenceDataset::IfraCategories],
            self::Codex => [ReferenceDataset::CodexOils],
            self::Did => [ReferenceDataset::DidList],
            self::Frame => [ReferenceDataset::FrameFormulations],
            self::Obf => [ReferenceDataset::ObfProducts],
            self::Pubchem => [ReferenceDataset::PubchemCompounds],
            self::Soap => [ReferenceDataset::SoapOils],
            self::Quality, self::Runs, self::Watch, self::Licences => [],
        };
    }

    /** Whether the tab lists imported rows (and so carries the "where this came from" panel). */
    public function isDataset(): bool
    {
        return $this->datasets() !== [];
    }

    /** The licence entry of config/reference_data.php this screen falls under (null for the screens about the imports themselves). */
    public function licenceKey(): ?string
    {
        return $this->datasets() === [] ? null : $this->datasets()[0]->licenceKey();
    }
}
