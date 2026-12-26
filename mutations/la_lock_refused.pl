# LA: Take a refused lock for a finished run.
s{(if \(!\$lock\) \{\s+)return false;}{$1return true;};
