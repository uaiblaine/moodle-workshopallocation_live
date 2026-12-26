# OC: Ignore the start of the assessment phase.
s{(function phase_switched.*?\{\s+)self::queue\(\$event\);}{$1}s;
