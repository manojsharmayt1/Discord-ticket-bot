<?php
/** Normalize dashboard quick filters into a bounded, inclusive date range. */
function dashboard_date_filter(string $range, string $startDate = '', string $endDate = ''): array {
    $today = new DateTimeImmutable('today');
    $range = strtolower(trim($range));
    if ($range === 'today') {
        $start = $today;
        $end = $today;
    } elseif ($range === 'yesterday') {
        $start = $today->modify('-1 day');
        $end = $start;
    } elseif (in_array($range, ['7', '30', '90'], true)) {
        $days = (int)$range;
        $end = $today;
        $start = $today->modify('-' . ($days - 1) . ' days');
    } elseif ($range === 'custom') {
        $parse = static function (string $value): ?DateTimeImmutable {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $date && $date->format('Y-m-d') === $value ? $date : null;
        };
        $start = $parse($startDate) ?? $today->modify('-6 days');
        $end = $parse($endDate) ?? $today;
        if ($end > $today) $end = $today;
        if ($start > $end) $start = $end->modify('-6 days');
        if ((int)$start->diff($end)->format('%a') > 365) $start = $end->modify('-365 days');
    } else {
        $range = '7';
        $end = $today;
        $start = $today->modify('-6 days');
    }

    $days = (int)$start->diff($end)->format('%a') + 1;
    $startText = $start->format('Y-m-d');
    $endText = $end->format('Y-m-d');
    if ($range === 'today') $label = 'Today';
    elseif ($range === 'yesterday') $label = 'Yesterday';
    elseif ($range === 'custom') $label = $start->format('d M Y') . ' – ' . $end->format('d M Y');
    else $label = 'Last ' . $days . ' days';

    return [
        'range' => $range,
        'start' => $startText,
        'end' => $endText,
        'days' => $days,
        'label' => $label,
    ];
}
