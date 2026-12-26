# VG: Hide the hidden groups from those who may see them.
s{ \|\| has_capability\('moodle/course:viewhiddengroups', [^\n]+\{\n}{) \{\n};
