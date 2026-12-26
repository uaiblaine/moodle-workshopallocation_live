# CB: Allocate in every phase.
s{ AND w\.phase = :phase}{};s{\s+'phase' => [^\n]+}{};
