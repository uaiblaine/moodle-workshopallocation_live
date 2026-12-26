# OB: Ignore a deleted submission.
s{(function submission_deleted.*?\{\s+)self::queue\(\$event\);}{$1}s;
