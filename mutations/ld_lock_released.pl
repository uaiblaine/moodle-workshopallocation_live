# LD: Keep the lock when the run fails.
s{\} finally \{\s+\$lock->release\(\);\s+\}}{\} finally \{\n        \}};
