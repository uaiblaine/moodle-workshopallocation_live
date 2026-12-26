# RE: Allocate people outside the grouping.
s{(\$capability, 0, true\).*?)if \(\$this->workshop->cm->groupingid\)}{$1if (false)}s;
