# RF: Pair within groups outside the grouping.
s{ AND gg\.groupingid = :groupingid'}{'};s{(group_memberships\(\): array.*?)\$params\['groupingid'\][^;]+;}{$1}s;
