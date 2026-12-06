--TEST--
PHPT runner splits the ARGS section the way a shell does
--ARGS--
"a b" c
--FILE--
<?php declare(strict_types=1);
print_r(array_slice($argv, 1));
--EXPECT--
Array
(
    [0] => a b
    [1] => c
)
