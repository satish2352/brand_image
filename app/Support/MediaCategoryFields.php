<?php

namespace App\Support;

/**
 * The fields some categories add on the Add / Edit Media form (Transit, Mall, Airport,
 * Office branding), with the labels that form uses. Detail pages show the filled ones
 * so a Transit media's vehicle count, a mall's name and so on are visible, not only
 * the hoarding fields.
 */
class MediaCategoryFields
{
    /** column => label, in the order the form asks for them. */
    public const FIELDS = [
        // Mall media
        'mall_name'     => 'Mall Name',
        'media_format'  => 'Media Format',
        // Airport branding
        'airport_name'  => 'Airport Name',
        'zone_type'     => 'Zone',
        'media_type'    => 'Media Type',
        // Transit (transmit) media
        'transit_type'  => 'Transit Type',
        'branding_type' => 'Branding Type',
        'vehicle_count' => 'Vehicle Count',
        // Office / corporate branding
        'building_name' => 'Building Name',
        'wall_length'   => 'Office Branding Type',   // asked as "Branding Type" on the office form
    ];

    /**
     * The filled category fields of one media row, label => value.
     *
     * @return array<string, string>
     */
    public static function for(object $media): array
    {
        $out = [];
        foreach (self::FIELDS as $column => $label) {
            $value = $media->{$column} ?? null;
            if ($value === null || trim((string) $value) === '') {
                continue;
            }
            $out[$label] = $column === 'vehicle_count' ? (string) (int) $value : (string) $value;
        }

        return $out;
    }
}
