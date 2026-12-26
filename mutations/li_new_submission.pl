# LI: Overlook a submission that came after the last run.
s{return !\$DB->record_exists_select\(}{return true \|\| \$DB->record_exists_select(};
