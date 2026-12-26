# WF: Let the requests of one person pile up.
s{if \(!\$lock\) \{\s+return false;\s+\}}{\$lock = \$lock ?: new \\core\\lock\\lock("x", new \\core\\lock\\installation_lock_factory("x"));};
