# TC: Stop at the first workshop that fails.
s{mtrace\(\"Workshop [^;]+;}{throw \$e;};
