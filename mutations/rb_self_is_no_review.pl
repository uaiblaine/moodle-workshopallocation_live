# RB: Count a self-assessment as a review.
s{if \(\$record->reviewerid == \$record->authorid\)}{if (false)};
