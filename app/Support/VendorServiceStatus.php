<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Applies the status a vendor picked in the create/edit form (Draft or Publish).
 *
 *  - draft   -> stays draft: only on the vendor's own "My …" list, never on public pages.
 *  - publish -> live on the public list pages, or "pending" when the module requires admin
 *               approval (an already-published item stays published).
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
            if ($row->exists && $row->getOriginal('status') === 'publish') {
                $row->status = 'publish';
                return;
            }
            $row->status = setting_item($approvalSettingKey, 0) ? 'pending' : 'publish';
        }
    }
}
