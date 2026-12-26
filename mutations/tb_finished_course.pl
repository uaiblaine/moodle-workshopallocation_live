# TB: Check finished courses.
s{c\.enddate = 0 OR c\.enddate > :enddate}{:enddate > 0};
