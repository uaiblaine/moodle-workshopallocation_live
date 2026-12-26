# RI: Count reviewers who left as reviewers.
s{if \(!isset\(\$left\[\$record->reviewerid\]\[\$record->authorid\]\)\)}{if (true)};
