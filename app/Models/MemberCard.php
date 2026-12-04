<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * The office's member ID card design: a CR80 portrait card (53.98 × 85.60
 * mm) with a background picture, the member's photo, name and the fields
 * chosen, a signature and who issues it. Positions are in % of the card.
 */
class MemberCard extends Model
{
    use BelongsToOffice;

    public const DEFAULTS = [
        'organization' => '', 'footer' => '', 'signatureLabel' => 'जारी गर्ने', 'shape' => 'rectangle',
        'photoX' => 29, 'photoY' => 20, 'photoW' => 42,
        'nameX' => 5, 'nameY' => 57, 'nameW' => 90, 'nameFont' => 16,
        'detailsX' => 8, 'detailsY' => 65, 'detailsW' => 84, 'font' => 11,
        'labelW' => 38, 'labelGap' => 5, 'detailGap' => 3, 'lineHeight' => 1.4,
        'fontStyle' => 'sans-bold', 'nameFontStyle' => 'serif-bold',
        'signatureX' => 63, 'signatureY' => 80, 'signatureW' => 30, 'signatureH' => 20, 'signatureLine' => 'off', 'signatureLineW' => 100,
        'footerX' => 6, 'footerY' => 92, 'footerFont' => 9,
        'issuerX' => 63, 'issuerY' => 90, 'issuerW' => 30, 'issuerFont' => 9,
        'fields' => [
            ['key' => 'membershipNo', 'label' => 'सदस्यता नं.'],
            ['key' => 'address', 'label' => 'ठेगाना'],
            ['key' => 'phone', 'label' => 'फोन'],
            ['key' => 'endDate', 'label' => 'मान्य मिति'],
        ],
    ];

    /** Fields a card can show besides the office's own (custom_...). */
    public const MEMBER_FIELDS = ['membershipNo', 'address', 'phone', 'endDate', 'joined'];

    protected $fillable = ['settings', 'background', 'signature'];

    protected $casts = ['settings' => 'array'];

    public static function current()
    {
        return static::firstOrNew([]);
    }

    /** The design with every setting filled in, and its pictures' addresses. */
    public function design()
    {
        return array_merge(self::DEFAULTS, $this->settings ?? [], [
            'background' => $this->background ? asset('storage/'.$this->background) : '',
            'signature' => $this->signature ? asset('storage/'.$this->signature) : '',
        ]);
    }
}
