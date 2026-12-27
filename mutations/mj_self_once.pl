# MJ: Add a self-assessment on each run.
s{!isset\(\$this->roster->selfassessing\[\$userid\]\) && \$this->roster->can_open}{\$this->roster->can_open};
