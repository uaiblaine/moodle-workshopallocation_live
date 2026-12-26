# WI: Say which activity is a workshop before asking who is asking.
s{( +self::validate_context\([^\n]+\n)( +\[, \$cm\] = [^\n]+\n)}{$2$1};
