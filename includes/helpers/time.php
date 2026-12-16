<?php
    /**
     * File: Helpers: Time
     * Dates, times, timezones and timing.
     */

    # Integer: $time_start
    # Times Chyrp.
    $time_start = 0;

    /**
     * Function: when
     * Returns date formatting for a string that isn't a regular time() value
     *
     * Parameters:
     *     $formatting - The formatting for date().
     *     $when - Time to base on. If it is not numeric it will be run through strtotime.
     *     $strftime - Use @strftime@ instead of @date@?
     */
    function when($formatting, $when, $strftime = false) {
        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        if ($strftime)
            return strftime_format($formatting, $time);
        else
            return date($formatting, $time);
    }

    /**
     * Function: strftime_format
     * Formats a timestamp with the conversion codes of @strftime@, which PHP deprecates.
     * Names follow the LC_TIME locale when the intl extension is loaded, and are in English otherwise.
     * In English, %c, %x and %X give the C locale's forms; glibc flags such as %-d aren't supported.
     *
     * Parameters:
     *     $format - The format, with @strftime@ codes such as @%B %d, %Y@.
     *     $time - A Unix timestamp.
     *
     * Returns:
     *     The formatted date.
     */
    function strftime_format($format, $time) {
        $format = strtr($format, array('%D' => '%m/%d/%y', '%F' => '%Y-%m-%d', '%h' => '%b', '%r' => '%I:%M:%S %p',
                                       '%R' => '%H:%M', '%T' => '%H:%M:%S'));
        $locale = preg_replace('/[.@].*$/', '', (string) setlocale(LC_TIME, 0));
        if (in_array($locale, array('', 'C', 'POSIX')))
            $locale = 'en_US';

        $intl = (extension_loaded('intl') and strpos($locale, 'en') !== 0);
        if (!$intl)
            $format = strtr($format, array('%c' => '%a %b %e %H:%M:%S %Y', '%x' => '%m/%d/%y', '%X' => '%H:%M:%S'));

        $context = preg_match('/%[de]/', $format) ? 'M' : 'L';
        $named = function ($pattern, $english) use ($intl, $locale, $time) {
            if (!$intl)
                return date($english, $time);

            $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE,
                                               date_default_timezone_get(), null, $pattern);
            return $formatter->format($time);
        };
        $styled = function ($date, $clock) use ($locale, $time) {
            return (new IntlDateFormatter($locale, $date, $clock, date_default_timezone_get()))->format($time);
        };

        return preg_replace_callback('/%([a-zA-Z%])/', function ($match) use ($time, $named, $styled, $context) {
            switch ($match[1]) {
                case 'a': return $named('EEE', 'D');
                case 'A': return $named('EEEE', 'l');
                case 'b': return $named($context == 'M' ? 'MMM' : 'LLL', 'M');
                case 'B': return $named($context == 'M' ? 'MMMM' : 'LLLL', 'F');
                case 'p': return $named('a', 'A');
                case 'P': return strtolower($named('a', 'A'));
                case 'c': return $styled(IntlDateFormatter::MEDIUM, IntlDateFormatter::MEDIUM);
                case 'x': return $styled(IntlDateFormatter::SHORT, IntlDateFormatter::NONE);
                case 'X': return $styled(IntlDateFormatter::NONE, IntlDateFormatter::MEDIUM);
                case 'C': return sprintf('%02d', intdiv((int) date('Y', $time), 100));
                case 'd': return date('d', $time);
                case 'e': return sprintf('%2d', date('j', $time));
                case 'g': return sprintf('%02d', date('o', $time) % 100);
                case 'G': return date('o', $time);
                case 'H': return date('H', $time);
                case 'I': return date('h', $time);
                case 'j': return sprintf('%03d', date('z', $time) + 1);
                case 'k': return sprintf('%2d', date('G', $time));
                case 'l': return sprintf('%2d', date('g', $time));
                case 'm': return date('m', $time);
                case 'M': return date('i', $time);
                case 'n': return "\n";
                case 's': return (string) $time;
                case 'S': return date('s', $time);
                case 't': return "\t";
                case 'u': return date('N', $time);
                case 'U': return sprintf('%02d', intdiv(date('z', $time) + 7 - date('w', $time), 7));
                case 'V': return date('W', $time);
                case 'w': return date('w', $time);
                case 'W': return sprintf('%02d', intdiv(date('z', $time) + 7 - ((date('w', $time) + 6) % 7), 7));
                case 'y': return date('y', $time);
                case 'Y': return date('Y', $time);
                case 'z': return date('O', $time);
                case 'Z': return date('T', $time);
                case '%': return '%';
            }

            return $match[0];
        }, $format);
    }

    /**
     * Function: datetime
     * Returns a standard datetime string based on either the passed timestamp or their time offset, usually for MySQL inserts.
     *
     * Parameters:
     *     $when - An optional timestamp.
     */
    function datetime($when = null) {
        fallback($when, time());

        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        return date("Y-m-d H:i:s", $time);
    }

    /**
     * Function: timer_start
     * Starts the timer.
     */
    function timer_start() {
        global $time_start;
        $mtime = explode(" ", microtime());
        $mtime = $mtime[1] + $mtime[0];
        $time_start = $mtime;
    }

    /**
     * Function: timer_stop
     * Stops the timer and returns the total time.
     *
     * Parameters:
     *     $precision - Number of decimals places to round to.
     *
     * Returns:
     *     A formatted number with the given $precision.
     */
    function timer_stop($precision = 3) {
        global $time_start;
        $mtime = microtime();
        $mtime = explode(" ", $mtime);
        $mtime = $mtime[1] + $mtime[0];
        $time_end = $mtime;
        $time_total = $time_end - $time_start;
        return number_format($time_total, $precision);
    }

    /**
     * Function: time_in_timezone
     * Returns the appropriate time() for representing a timezone.
     *
     * Parameters:
     *     $timezone - The timezone to get the time of, e.g. "Europe/Berlin".
     */
    function time_in_timezone($timezone) {
        $orig = get_timezone();
        set_timezone($timezone);
        $time = date("F jS, Y, g:i A");
        set_timezone($orig);
        return strtotime($time);
    }

    /**
     * Function: timezones
     * Returns an array of timezones that have unique offsets. Doesn't count deprecated timezones.
     *
     * Parameters:
     *     $current - A timezone to include in any case, if PHP knows it.
     */
    function timezones($current = null) {
        $zones = array();

        $deprecated = array("Brazil/Acre", "Brazil/DeNoronha", "Brazil/East", "Brazil/West", "Canada/Atlantic", "Canada/Central", "Canada/East-Saskatchewan", "Canada/Eastern", "Canada/Mountain", "Canada/Newfoundland", "Canada/Pacific", "Canada/Saskatchewan", "Canada/Yukon", "CET", "Chile/Continental", "Chile/EasterIsland", "CST6CDT", "Cuba", "EET", "Egypt", "Eire", "EST", "EST5EDT", "Etc/GMT", "Etc/GMT+0", "Etc/GMT+1", "Etc/GMT+10", "Etc/GMT+11", "Etc/GMT+12", "Etc/GMT+2", "Etc/GMT+3", "Etc/GMT+4", "Etc/GMT+5", "Etc/GMT+6", "Etc/GMT+7", "Etc/GMT+8", "Etc/GMT+9", "Etc/GMT-0", "Etc/GMT-1", "Etc/GMT-10", "Etc/GMT-11", "Etc/GMT-12", "Etc/GMT-13", "Etc/GMT-14", "Etc/GMT-2", "Etc/GMT-3", "Etc/GMT-4", "Etc/GMT-5", "Etc/GMT-6", "Etc/GMT-7", "Etc/GMT-8", "Etc/GMT-9", "Etc/GMT0", "Etc/Greenwich", "Etc/UCT", "Etc/Universal", "Etc/UTC", "Etc/Zulu", "Factory", "GB", "GB-Eire", "GMT", "GMT+0", "GMT-0", "GMT0", "Greenwich", "Hongkong", "HST", "Iceland", "Iran", "Israel", "Jamaica", "Japan", "Kwajalein", "Libya", "MET", "Mexico/BajaNorte", "Mexico/BajaSur", "Mexico/General", "MST", "MST7MDT", "Navajo", "NZ", "NZ-CHAT", "Poland", "Portugal", "PRC", "PST8PDT", "ROC", "ROK", "Singapore", "Turkey", "UCT", "Universal", "US/Alaska", "US/Aleutian", "US/Arizona", "US/Central", "US/East-Indiana", "US/Eastern", "US/Hawaii", "US/Indiana-Starke", "US/Michigan", "US/Mountain", "US/Pacific", "US/Pacific-New", "US/Samoa", "W-SU", "WET", "Zulu");

        $names = timezone_identifiers_list();
        if (isset($current) and !in_array($current, $names) and in_array($current, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC)))
            $names[] = $current;

        foreach ($names as $zone)
            if ($zone === $current or !in_array($zone, $deprecated))
                $zones[] = array("name" => $zone,
                                 "now" => time_in_timezone($zone));

        usort($zones, function($a, $b) {
            return $a['now'] <=> $b['now'];
        });

        return $zones;
    }

    /**
     * Function: set_timezone
     * Sets the timezone.
     *
     * Parameters:
     *     $timezone - The timezone to set.
     */
    function set_timezone($timezone) {
        if (function_exists("date_default_timezone_set"))
            date_default_timezone_set($timezone);
        else
            ini_set("date.timezone", $timezone);
    }

    /**
     * Function: get_timezone()
     * Returns the current timezone.
     */
    function get_timezone() {
        if (function_exists("date_default_timezone_set"))
            return date_default_timezone_get();
        else
            return ini_get("date.timezone");
    }

    /**
     * Function: relative_time
     * Returns the difference between the given timestamps or now.
     *
     * Parameters:
     *     $when - Timestamp or date string to compare to.
     *     $from - Timestamp to compare from. If not specified, defaults to now.
     *
     * Returns:
     *     A string formatted like "3 days ago" or "3 days from now".
     */
    function relative_time($when, $from = null) {
        fallback($from, time());

        $time = (is_numeric($when)) ? $when : strtotime($when) ;

        $difference = $from - $time;

        if ($difference < 0) {
            $word = "from now";
            $difference = -$difference;
        } elseif ($difference > 0)
            $word = "ago";
        else
            return "just now";

        $units = array("second"     => 1,
                       "minute"     => 60,
                       "hour"       => 60 * 60,
                       "day"        => 60 * 60 * 24,
                       "week"       => 60 * 60 * 24 * 7,
                       "month"      => 60 * 60 * 24 * 30,
                       "year"       => 60 * 60 * 24 * 365,
                       "decade"     => 60 * 60 * 24 * 365 * 10,
                       "century"    => 60 * 60 * 24 * 365 * 100,
                       "millennium" => 60 * 60 * 24 * 365 * 1000);

        $possible_units = array();
        foreach ($units as $name => $val)
            if (($name == "week" and $difference >= ($val * 2)) or # Only say "weeks" after two have passed.
                ($name != "week" and $difference >= $val))
                $unit = $possible_units[] = $name;

        $precision = (int) in_array("year", $possible_units);
        $amount = round($difference / $units[$unit], $precision);

        return $amount." ".pluralize($unit, $amount)." ".$word;
    }

    /**
     * Function: now
     * Alias to strtotime, for prettiness like now("+1 day").
     *
     * Parameters:
     *     $when - A date/time string.
     */
    function now($when) {
        return strtotime($when);
    }
