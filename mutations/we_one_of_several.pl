# WE: Start an allocation for somebody who already has something to assess.
s{\$participant->state === participant::WAITING}{\$participant->missing && \$participant->state !== participant::CLOSED};
