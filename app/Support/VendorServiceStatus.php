<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Applies the status a vendor picked in the create/edit form (Draft or Publish).
 *
 *  - draft   -> stays draft: only on the vendor's own "My …" list, never on public pages.
 *  - publish -> live on the public list pages, or "pending" when the module requires admin
 *               approval. An already-published item stays published unless a material field
 *               (title, content, price, images, location, video) changed — then it is reviewed again.
 *  - nothing sent -> the controller's default is kept.
 */
class VendorServiceStatus
{
    public static function apply($row, Request $request, string $approvalSettingKey): void
    {
        $requested = strtolower(trim((string) $request->input('status', '')));

        if ($requested === 'draft') {
            $row->status = 'draft';
            return;
        }

        if ($requested === 'publish') {
            $needsApproval = (bool) setting_item($approvalSettingKey, 0);
            if ($row->exists && $row->getOriginal('status') === 'publish') {
                // Material edits to a live listing go back to review when approval is required;
                // small changes (e.g. min stay, fees) keep it live.
                $row->status = ($needsApproval && $row->isDirty(self::MATERIAL_FIELDS)) ? 'pending' : 'publish';
                return;
            }
            if ($row->exists && $row->getOriginal('status') === 'pending') {
                $row->status = 'pending';
                return;
            }
            $row->status = $needsApproval ? 'pending' : 'publish';
        }
    }

    /** Fields whose change on a published listing needs admin review again. */
    public const MATERIAL_FIELDS = [
        'title', 'content', 'price', 'sale_price', 'image_id', 'banner_image_id', 'gallery',
        'address', 'location_id', 'map_lat', 'map_lng', 'video',
    ];
}
