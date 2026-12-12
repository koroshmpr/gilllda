<?php
function gregorian_to_jalali($gy, $gm, $gd) {
	$g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
	$j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);

	if ($gy > 1600) {
		$jy = 979;
		$gy -= 1600;
	} else {
		$jy = 0;
		$gy -= 621;
	}

	$gy2 = ($gm > 2) ? ($gy + 1) : $gy;
	$days = (365 * $gy) + (int)(($gy2 + 3) / 4) - (int)(($gy2 + 99) / 100) + (int)(($gy2 + 399) / 400) - 80 + $gd;

	for ($i = 0; $i < ($gm - 1); ++$i) {
		$days += $g_days_in_month[$i];
	}

	$jy += 33 * (int)($days / 12053);
	$days %= 12053;
	$jy += 4 * (int)($days / 1461);
	$days %= 1461;

	if ($days > 365) {
		$jy += (int)(($days - 1) / 365);
		$days = ($days - 1) % 365;
	}

	for ($i = 0; ($i < 11) && ($days >= $j_days_in_month[$i]); ++$i) {
		$days -= $j_days_in_month[$i];
	}

	$jm = $i + 1;
	$jd = $days + 1;

	return array($jy, $jm, $jd);
}

function shamsi_date($format, $timestamp = null) {
	if (!$timestamp) {
		$timestamp = time();
	}

	// Calendar day in the site's timezone (date() would use UTC and be a day off around midnight).
	$dt = (new DateTimeImmutable('@' . (int) $timestamp))->setTimezone(function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('Asia/Tehran'));
	list($jy, $jm, $jd) = gregorian_to_jalali((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'));

	$persian_months = [
		'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
		'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'
	];

	// One pass over the format, like date(): Y y m n d j F are replaced, everything else is kept.
	$map = [
		'Y' => (string) $jy,
		'y' => substr((string) $jy, -2),
		'm' => str_pad($jm, 2, '0', STR_PAD_LEFT),
		'n' => (string) (int) $jm,
		'd' => str_pad($jd, 2, '0', STR_PAD_LEFT),
		'j' => (string) (int) $jd,
		'F' => $persian_months[$jm - 1],
	];
	$formatted_date = '';
	foreach (preg_split('//u', (string) $format, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
		$formatted_date .= $map[$ch] ?? $ch;
	}

	return $formatted_date;
}
