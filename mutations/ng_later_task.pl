# NG: Tell people the same thing once per allocation.
s{array_diff\(\$data->reviewerids, [^;]+;}{\$data->reviewerids;};
