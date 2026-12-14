<?php

/** @noinspection ClassConstantCanBeUsedInspection */

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\Symbol\Reflector;

use Humbug\PhpScoper\Symbol\SymbolRegistry;
use JetBrains\PHPStormStub\PhpStormStubsMap;
use function array_keys;
use function array_merge;

/**
 * Tells whether a class, function or constant is internal, i.e. provided by PHP
 * or one of its extensions. This is to complement information that may not be
 * available in the PhpStorm stubs.
 *
 * @private
 */
final readonly class InternalSymbolReflector
{
    private const MISSING_CLASSES = [
        'Deprecated',

        // https://youtrack.jetbrains.com/issue/WI-29503
        'MongoInsertBatch',
        'MongoDeleteBatch',

        // PHP 8.4
        // TODO: to report
        'Dom\DOMException',

        // PHP 8.6
        // TODO: to report
        'Io\IoException',
        'Io\Poll\Backend',
        'Io\Poll\BackendUnavailableException',
        'Io\Poll\Context',
        'Io\Poll\Event',
        'Io\Poll\FailedContextInitializationException',
        'Io\Poll\FailedHandleAddException',
        'Io\Poll\FailedPollOperationException',
        'Io\Poll\FailedPollWaitException',
        'Io\Poll\FailedWatcherModificationException',
        'Io\Poll\Handle',
        'Io\Poll\HandleAlreadyWatchedException',
        'Io\Poll\InactiveWatcherException',
        'Io\Poll\InvalidHandleException',
        'Io\Poll\PollException',
        'Io\Poll\Watcher',
        'IntlNumberRangeFormatter',
        'Openssl\OpensslException',
        'Openssl\Psk',
        'Openssl\Session',
        'Snmp\Mib',
        'Snmp\OidOutput',
        'Snmp\Output',
        'Snmp\StringOutput',
        'SortDirection',
        'StreamError',
        'StreamErrorCode',
        'StreamErrorMode',
        'StreamErrorStore',
        'StreamException',
        'StreamPollHandle',
        'Time\Duration',
        'Time\TimeException',
        'Uri\Rfc3986\UriBuilder',
        'Uri\Rfc3986\UriHostType',
        'Uri\Rfc3986\UriType',
        'Uri\WhatWg\UrlBuilder',
        'Uri\WhatWg\UrlHostType',
        'Uri\WhatWg\UrlPercentEncodingMode',

        // ext-krb5
        // TODO: to report
        'GSSAPIChannelBinding',
        'GSSAPIContext',
        'KADM5',
        'KADM5Policy',
        'KADM5Principal',
        'KADM5TLData',
        'KRB5CCache',
        'KRB5NegotiateAuth',

        // ext-turbocov
        // TODO: to report
        'turbocov\CannotCollectException',
    ];

    private const MISSING_FUNCTIONS = [
        // https://youtrack.jetbrains.com/issue/WI-53323
        'tideways_xhprof_enable',
        'tideways_xhprof_disable',

        // https://youtrack.jetbrains.com/issue/WI-29503
        'bson_encode',
        'bson_decode',

        // https://youtrack.jetbrains.com/issue/WI-74920
        'swoole_async_dns_lookup',
        'swoole_async_readfile',
        'swoole_async_write',
        'swoole_async_writefile',

        // https://youtrack.jetbrains.com/issue/WI-74922
        'ssdeep_fuzzy_compare',
        'ssdeep_fuzzy_hash',
        'ssdeep_fuzzy_hash_filename',

        // https://youtrack.jetbrains.com/issue/WI-74918
        'ps_add_bookmark',
        'ps_add_launchlink',
        'ps_add_locallink',
        'ps_add_note',
        'ps_add_pdflink',
        'ps_add_weblink',
        'ps_arc',
        'ps_arcn',
        'ps_begin_page',
        'ps_begin_pattern',
        'ps_begin_template',
        'ps_circle',
        'ps_clip',
        'ps_close_image',
        'ps_close',
        'ps_closepath_stroke',
        'ps_closepath',
        'ps_continue_text',
        'ps_curveto',
        'ps_delete',
        'ps_end_page',
        'ps_end_pattern',
        'ps_end_template',
        'ps_fill_stroke',
        'ps_fill',
        'ps_findfont',
        'ps_get_buffer',
        'ps_get_parameter',
        'ps_get_value',
        'ps_hyphenate',
        'ps_include_file',
        'ps_lineto',
        'ps_makespotcolor',
        'ps_moveto',
        'ps_new',
        'ps_open_file',
        'ps_open_image_file',
        'ps_open_image',
        'ps_open_memory_image',
        'ps_place_image',
        'ps_rect',
        'ps_restore',
        'ps_rotate',
        'ps_save',
        'ps_scale',
        'ps_set_border_color',
        'ps_set_border_dash',
        'ps_set_border_style',
        'ps_set_info',
        'ps_set_parameter',
        'ps_set_text_pos',
        'ps_set_value',
        'ps_setcolor',
        'ps_setdash',
        'ps_setflat',
        'ps_setfont',
        'ps_setgray',
        'ps_setlinecap',
        'ps_setlinejoin',
        'ps_setlinewidth',
        'ps_setmiterlimit',
        'ps_setoverprintmode',
        'ps_setpolydash',
        'ps_shading_pattern',
        'ps_shading',
        'ps_shfill',
        'ps_show_boxed',
        'ps_show_xy2',
        'ps_show_xy',
        'ps_show2',
        'ps_show',
        'ps_string_geometry',
        'ps_stringwidth',
        'ps_stroke',
        'ps_symbol_name',
        'ps_symbol_width',
        'ps_symbol',
        'ps_translate',

        // https://youtrack.jetbrains.com/issue/WI-74919
        'yaz_addinfo',
        'yaz_ccl_conf',
        'yaz_ccl_parse',
        'yaz_close',
        'yaz_connect',
        'yaz_database',
        'yaz_element',
        'yaz_errno',
        'yaz_error',
        'yaz_es_result',
        'yaz_es',
        'yaz_get_option',
        'yaz_hits',
        'yaz_itemorder',
        'yaz_present',
        'yaz_range',
        'yaz_record',
        'yaz_scan_result',
        'yaz_scan',
        'yaz_schema',
        'yaz_search',
        'yaz_set_option',
        'yaz_sort',
        'yaz_syntax',
        'yaz_wait',

        // https://youtrack.jetbrains.com/issue/WI-74923
        'setproctitle',
        'setthreadtitle',

        // https://youtrack.jetbrains.com/issue/WI-74927
        'mysql_drop_db',
        'mysql_create_db',

        // https://youtrack.jetbrains.com/issue/WI-74928
        'event_base_reinit',
        'event_priority_set',

        // https://youtrack.jetbrains.com/issue/WI-74965
        'uv_get_addrinfo',
        'uv_is_writeable',
        'ares_ghostbyname',
        'uv_async_asend',
        'uv_signal_init',
        'uv_signal_start',

        // PHP 8.3
        'ldap_connect_wallet',
        'posix_pathconf',
        'posix_fpathconf',

        // Removed in https://github.com/JetBrains/phpstorm-stubs/pull/1627
        'ares_gethostbyname',
        'uv_ares_init_options',
        'uv_handle_type',
        'uv_read2_start',

        // PHP 8.4
        // TODO: To report
        'openssl_password_hash',
        'openssl_password_verify',
        'pcntl_getqos_class',
        'pcntl_setqos_class',
        'pcntl_setns',

        // PHP 8.5
        // TODO: To report
        'enchant_dict_remove_from_session',
        'enchant_dict_remove',

        // PHP 8.6
        // TODO: To report
        'clamp',
        'gmp_powm_sec',
        'gmp_prevprime',
        'grapheme_strrev',
        'locale_get_display_keyword',
        'locale_get_display_keyword_value',
        'mysqli_quote_string',
        'snmp_init_mib',
        'snmp_set_mib_option',
        'snmp_set_output_option',
        'snmp_set_string_output_format',
        'sodium_bin2ip',
        'sodium_crypto_ipcrypt_decrypt',
        'sodium_crypto_ipcrypt_encrypt',
        'sodium_crypto_ipcrypt_keygen',
        'sodium_crypto_ipcrypt_nd_decrypt',
        'sodium_crypto_ipcrypt_nd_encrypt',
        'sodium_crypto_ipcrypt_nd_keygen',
        'sodium_crypto_ipcrypt_ndx_decrypt',
        'sodium_crypto_ipcrypt_ndx_encrypt',
        'sodium_crypto_ipcrypt_ndx_keygen',
        'sodium_crypto_ipcrypt_pfx_decrypt',
        'sodium_crypto_ipcrypt_pfx_encrypt',
        'sodium_crypto_ipcrypt_pfx_keygen',
        'sodium_crypto_kem_dec',
        'sodium_crypto_kem_enc',
        'sodium_crypto_kem_keypair',
        'sodium_crypto_kem_mlkem768_dec',
        'sodium_crypto_kem_mlkem768_enc',
        'sodium_crypto_kem_mlkem768_keypair',
        'sodium_crypto_kem_mlkem768_publickey',
        'sodium_crypto_kem_mlkem768_secretkey',
        'sodium_crypto_kem_mlkem768_seed_keypair',
        'sodium_crypto_kem_publickey',
        'sodium_crypto_kem_secretkey',
        'sodium_crypto_kem_seed_keypair',
        'sodium_crypto_xof_shake128',
        'sodium_crypto_xof_shake128_init',
        'sodium_crypto_xof_shake128_squeeze',
        'sodium_crypto_xof_shake128_update',
        'sodium_crypto_xof_shake256',
        'sodium_crypto_xof_shake256_init',
        'sodium_crypto_xof_shake256_squeeze',
        'sodium_crypto_xof_shake256_update',
        'sodium_crypto_xof_turboshake128',
        'sodium_crypto_xof_turboshake128_init',
        'sodium_crypto_xof_turboshake128_squeeze',
        'sodium_crypto_xof_turboshake128_update',
        'sodium_crypto_xof_turboshake256',
        'sodium_crypto_xof_turboshake256_init',
        'sodium_crypto_xof_turboshake256_squeeze',
        'sodium_crypto_xof_turboshake256_update',
        'sodium_ip2bin',
        'stream_clear_errors',
        'stream_last_errors',
        'stream_socket_get_crypto_status',
        'Uri\WhatWg\url_percent_encode',

        // ext-php_debugger
        // TODO: to report
        'php_debugger_break',
        'php_debugger_connect_to_client',
        'php_debugger_info',
        'php_debugger_is_debugger_active',
        'php_debugger_notify',

        // ext-turbocov
        // TODO: to report
        'turbocov\ensure_can_collect',
        'turbocov\get_debug_info',
        'turbocov\get_executable_lines',
        'turbocov\get_status',
        'turbocov\start',
        'turbocov\stop',
    ];

    /**
     * Basically mirrors https://github.com/nikic/PHP-Parser/blob/9aebf377fcdf205b2156cb78c0bd6e7b2003f106/lib/PhpParser/Lexer.php#L430.
     */
    private const MISSING_CONSTANTS = [
        // https://github.com/humbug/php-scoper/issues/618
        'TRUE',
        'FALSE',
        'NULL',

        // https://youtrack.jetbrains.com/issue/WI-53323
        'TIDEWAYS_XHPROF_FLAGS_MEMORY',
        'TIDEWAYS_XHPROF_FLAGS_MEMORY_MU',
        'TIDEWAYS_XHPROF_FLAGS_MEMORY_PMU',
        'TIDEWAYS_XHPROF_FLAGS_CPU',
        'TIDEWAYS_XHPROF_FLAGS_NO_BUILTINS',
        'TIDEWAYS_XHPROF_FLAGS_MEMORY_ALLOC',
        'TIDEWAYS_XHPROF_FLAGS_MEMORY_ALLOC_AS_MU',

        // https://youtrack.jetbrains.com/issue/WI-74918/Missing-PostScript-extension-symbols
        'ps_LINECAP_BUTT',
        'ps_LINECAP_ROUND',
        'ps_LINECAP_SQUARED',
        'ps_LINEJOIN_MITER',
        'ps_LINEJOIN_ROUND',
        'ps_LINEJOIN_BEVEL',

        // ext-sockets, since PHP 7.2 but only defined if the libc declares them,
        // which glibc does since PHP 8.4: https://github.com/php/php-src/pull/14651
        // TODO: to report
        'AI_CANONIDN',
        'AI_IDN',

        // PHP 8.4
        // TODO: to report
        'IP_PORTRANGE',
        'IP_PORTRANGE_DEFAULT',
        'IP_PORTRANGE_HIGH',
        'IP_PORTRANGE_LOW',
        'P_GID',
        'P_JAILID',
        'P_SID',
        'P_UID',
        'SIGCKPT',
        'SIGCKPTEXIT',
        'SO_EXCLBIND',
        'SO_EXCLUSIVEADDRUSE',
        'SO_LINGER_SEC',
        'SO_NOSIGPIPE',
        'SOCK_CONN_DGRAM',
        'ZEND_VERIFY_TYPE_INFERENCE',

        // PHP 8.5
        // TODO: to report
        'IP_BINDANY',
        'TCP_BBR_ALGORITHM',
        'TCP_FUNCTION_ALIAS',
        'TCP_FUNCTION_BLK',
        'TCP_REUSPORT_LB_NUMA',
        'TCP_REUSPORT_LB_NUMA_CURDOM',
        'TCP_REUSPORT_LB_NUMA_NODOM',

        // PHP 8.6
        // TODO: to report
        'AF_UNSPEC',
        'ARRAY_FILTER_USE_VALUE',
        'CURL_READFUNC_ABORT',
        'CURL_SEEKFUNC_CANTSEEK',
        'CURL_SEEKFUNC_FAIL',
        'CURL_SEEKFUNC_OK',
        'CURLINFO_SIZE_DELIVERED',
        'CURLOPT_SEEKFUNCTION',
        'EAI_ADDRFAMILY',
        'EAI_AGAIN',
        'EAI_ALLDONE',
        'EAI_BADFLAGS',
        'EAI_CANCELED',
        'EAI_FAIL',
        'EAI_FAMILY',
        'EAI_IDN_ENCODE',
        'EAI_INPROGRESS',
        'EAI_INTR',
        'EAI_NODATA',
        'EAI_NONAME',
        'EAI_NOTCANCELED',
        'EAI_OVERFLOW',
        'EAI_SERVICE',
        'EAI_SOCKTYPE',
        'EAI_SYSTEM',
        'MYSQLI_OPT_COMPRESS',
        'OPENSSL_RSA_PSS_SALTLEN_AUTO',
        'OPENSSL_RSA_PSS_SALTLEN_DIGEST',
        'OPENSSL_RSA_PSS_SALTLEN_MAX',
        'SO_DETACH_REUSEPORT_BPF',
        'SODIUM_CRYPTO_IPCRYPT_BYTES',
        'SODIUM_CRYPTO_IPCRYPT_KEYBYTES',
        'SODIUM_CRYPTO_IPCRYPT_ND_INPUTBYTES',
        'SODIUM_CRYPTO_IPCRYPT_ND_KEYBYTES',
        'SODIUM_CRYPTO_IPCRYPT_ND_OUTPUTBYTES',
        'SODIUM_CRYPTO_IPCRYPT_ND_TWEAKBYTES',
        'SODIUM_CRYPTO_IPCRYPT_NDX_INPUTBYTES',
        'SODIUM_CRYPTO_IPCRYPT_NDX_KEYBYTES',
        'SODIUM_CRYPTO_IPCRYPT_NDX_OUTPUTBYTES',
        'SODIUM_CRYPTO_IPCRYPT_NDX_TWEAKBYTES',
        'SODIUM_CRYPTO_IPCRYPT_PFX_BYTES',
        'SODIUM_CRYPTO_IPCRYPT_PFX_KEYBYTES',
        'SODIUM_CRYPTO_KEM_CIPHERTEXTBYTES',
        'SODIUM_CRYPTO_KEM_KEYPAIRBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_CIPHERTEXTBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_KEYPAIRBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_PUBLICKEYBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_SECRETKEYBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_SEEDBYTES',
        'SODIUM_CRYPTO_KEM_MLKEM768_SHAREDSECRETBYTES',
        'SODIUM_CRYPTO_KEM_PUBLICKEYBYTES',
        'SODIUM_CRYPTO_KEM_SECRETKEYBYTES',
        'SODIUM_CRYPTO_KEM_SEEDBYTES',
        'SODIUM_CRYPTO_KEM_SHAREDSECRETBYTES',
        'SODIUM_CRYPTO_XOF_SHAKE128_BLOCKBYTES',
        'SODIUM_CRYPTO_XOF_SHAKE128_STATEBYTES',
        'SODIUM_CRYPTO_XOF_SHAKE256_BLOCKBYTES',
        'SODIUM_CRYPTO_XOF_SHAKE256_STATEBYTES',
        'SODIUM_CRYPTO_XOF_TURBOSHAKE128_BLOCKBYTES',
        'SODIUM_CRYPTO_XOF_TURBOSHAKE128_STATEBYTES',
        'SODIUM_CRYPTO_XOF_TURBOSHAKE256_BLOCKBYTES',
        'SODIUM_CRYPTO_XOF_TURBOSHAKE256_STATEBYTES',
        'STREAM_CRYPTO_STATUS_NONE',
        'STREAM_CRYPTO_STATUS_WANT_READ',
        'STREAM_CRYPTO_STATUS_WANT_WRITE',
        'TCP_USER_TIMEOUT',

        // ext-krb5
        // TODO: to report
        'GSS_C_ACCEPT',
        'GSS_C_ANON_FLAG',
        'GSS_C_BOTH',
        'GSS_C_CONF_FLAG',
        'GSS_C_DELEG_FLAG',
        'GSS_C_INITIATE',
        'GSS_C_INTEG_FLAG',
        'GSS_C_MUTUAL_FLAG',
        'GSS_C_NO_NAME',
        'GSS_C_PROT_READY_FLAG',
        'GSS_C_REPLAY_FLAG',
        'GSS_C_SEQUENCE_FLAG',
        'GSS_C_TRANS_FLAG',
        'KRB5_TL_DB_ARGS',
    ];

    public static function createWithPhpStormStubs(): self
    {
        return new self(
            self::createSymbolList(
                array_keys(PhpStormStubsMap::CLASSES),
                self::MISSING_CLASSES,
            ),
            self::createSymbolList(
                array_keys(PhpStormStubsMap::FUNCTIONS),
                self::MISSING_FUNCTIONS,
            ),
            self::createConstantSymbolList(
                array_keys(PhpStormStubsMap::CONSTANTS),
                self::MISSING_CONSTANTS,
            ),
        );
    }

    public static function createEmpty(): self
    {
        return new self(
            SymbolRegistry::create(),
            SymbolRegistry::create(),
            SymbolRegistry::createForConstants(),
        );
    }

    private function __construct(
        private SymbolRegistry $classes,
        private SymbolRegistry $functions,
        private SymbolRegistry $constants,
    ) {
    }

    public function withAdditionalSymbols(
        SymbolRegistry $classNames,
        SymbolRegistry $functionNames,
        SymbolRegistry $constantNames,
    ): self {
        return new self(
            $this->classes->merge($classNames),
            $this->functions->merge($functionNames),
            $this->constants->merge($constantNames),
        );
    }

    public function isClassInternal(string $name): bool
    {
        return $this->classes->matches($name);
    }

    public function isFunctionInternal(string $name): bool
    {
        return $this->functions->matches($name);
    }

    public function isConstantInternal(string $name): bool
    {
        return $this->constants->matches($name);
    }

    /**
     * @param string[] $sources
     */
    private static function createSymbolList(array ...$sources): SymbolRegistry
    {
        return SymbolRegistry::create(
            array_merge(...$sources),
        );
    }

    /**
     * @param string[] $sources
     */
    private static function createConstantSymbolList(array ...$sources): SymbolRegistry
    {
        return SymbolRegistry::createForConstants(
            array_merge(...$sources),
        );
    }
}
