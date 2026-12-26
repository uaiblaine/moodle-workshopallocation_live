# MA: Give everyone work with the option off.
s{return \$this->atleastone && }{return };s{if \(\$this->atleastone\)}{if (true)};
