# CC: Allocate after the assessment deadline.
s{w\.assessmentend = 0 OR w\.assessmentend > :now}{:now > 0};
