# OB: Ignore a deleted submission.
s{(function submission_deleted[^\}]*?)self::queue\(\$event\);}{$1}s;
