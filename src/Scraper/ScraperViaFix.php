<?php
/**
 * Scrapeer, a tiny PHP library that lets you scrape
 * HTTP(S) and UDP trackers for torrent information.
 *
 * Licensed under a Creative Commons
 * Attribution-ShareAlike 3.0 Unported License
 * http://creativecommons.org/licenses/by-sa/3.0
 *
 * Written by TryHackX, see NOTICE.md.
 *
 * @package Scrapeer
 */

namespace Scrapeer;

class ScraperViaFix extends Scraper {

    /** @var callable(string): ?string */
    private $resolver;

    /**
     * @param callable(string): ?string $resolver the one address to connect to for a host name, null forbids the connection
     */
    public function __construct( callable $resolver ) {
        $this->resolver = $resolver;
    }

    protected function http_request( $query, $host, $port ) {
        $redirects_left = $this->max_redirects;

        while ( true ) {
            list( $response, $headers, $status ) = $this->single_curl_request( $query );
            $location = $status >= 300 && $status < 400 ? $this->http_header_value( $headers, 'Location' ) : '';

            if ( '' === $location || $redirects_left-- <= 0 ) {
                return $response;
            }

            $query = $this->resolve_redirect_url( $query, $location );
        }
    }

    protected function udp_create_connection( $host, $port ) {
        if ( ! function_exists( 'socket_create' ) ) {
            throw new \Exception( 'The sockets extension of PHP is missing.' );
        }

        $ip = $this->pinned_ip( $host );
        $socket = @socket_create( str_contains( $ip, ':' ) ? AF_INET6 : AF_INET, SOCK_DGRAM, SOL_UDP );

        if ( false === $socket ) {
            throw new \Exception( "Couldn't create socket." );
        }

        $timeout = array( 'sec' => $this->timeout, 'usec' => 0 );
        socket_set_option( $socket, SOL_SOCKET, SO_RCVTIMEO, $timeout );
        socket_set_option( $socket, SOL_SOCKET, SO_SNDTIMEO, $timeout );

        if ( false === @socket_connect( $socket, $ip, $port ) ) {
            throw new \Exception( "Couldn't connect to socket." );
        }

        return $socket;
    }

    private function pinned_ip( $host ) {
        $ip = call_user_func( $this->resolver, trim( $host, '[]' ) );

        if ( null === $ip ) {
            throw new \Exception( 'Blocked or unknown tracker host (' . $host . ').' );
        }

        return $ip;
    }

    /**
     * The name is looked up and checked once, and the connection goes to exactly that address, so it cannot change in between.
     *
     * @return array{0: string, 1: string[], 2: int}
     */
    private function single_curl_request( $url ) {
        if ( ! function_exists( 'curl_init' ) ) {
            throw new \Exception( 'The curl extension of PHP is missing.' );
        }

        $parts = parse_url( $url );
        $host = isset( $parts['host'] ) ? $parts['host'] : '';
        $port = isset( $parts['port'] ) ? $parts['port'] : ( isset( $parts['scheme'] ) && 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
        $ip = $this->pinned_ip( $host );
        $headers = array();
        $body = '';

        $ch = curl_init();
        curl_setopt_array( $ch, array(
            CURLOPT_URL            => $url,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE        => array( trim( $host, '[]' ) . ':' . $port . ':' . ( str_contains( $ip, ':' ) ? '[' . $ip . ']' : $ip ) ),
            CURLOPT_HEADERFUNCTION => function ( $ch, $line ) use ( &$headers ) {
                $headers[] = $line;

                return strlen( $line );
            },
            CURLOPT_WRITEFUNCTION  => function ( $ch, $data ) use ( &$body ) {
                $body .= substr( $data, 0, self::MAX_RESPONSE_BYTES - strlen( $body ) );

                return strlen( $body ) < self::MAX_RESPONSE_BYTES ? strlen( $data ) : 0;
            },
        ) );
        curl_exec( $ch );

        if ( ! in_array( curl_errno( $ch ), array( 0, CURLE_WRITE_ERROR ), true ) ) {
            throw new \Exception( 'No answer (' . $host . ':' . $port . '): ' . curl_error( $ch ) );
        }

        return array( $body, $headers, (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE ) );
    }
}
