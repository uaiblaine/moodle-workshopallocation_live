# WG: Make the other requests of the person wait.
s{get_lock\("user_\$USER->id", 0,}{get_lock("user_\$USER->id", 5,};
