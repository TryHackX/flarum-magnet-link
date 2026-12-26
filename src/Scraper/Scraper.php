<?php
/**
 * Scrapeer, a tiny PHP library that lets you scrape
 * HTTP(S) and UDP trackers for torrent information.
 *
 * This file is extensively based on Johannes Zinnau's
 * work, which can be found at https://goo.gl/7hyjde
 *
 * Licensed under a Creative Commons
 * Attribution-ShareAlike 3.0 Unported License
 * http://creativecommons.org/licenses/by-sa/3.0
 *
 * Changed by TryHackX, see NOTICE.md.
 *
 * @package Scrapeer
 */

namespace Scrapeer;

abstract class Scraper {

    const MAX_RESPONSE_BYTES = 65536;

    protected $timeout = 2;

    protected $max_redirects = 0;

    public function set_max_redirects( $max ) {
        $this->max_redirects = max( 0, (int) $max );
    }

    /**
     * @param string[] $infohashes 40 hexadecimal digits each, at most 64 of them
     * @param string   $tracker    http://, https:// or udp:// address
     * @param int      $timeout    seconds
     * @return array<string, array{seeders:int, completed:int, leechers:int}> only the torrents that the tracker knows
     * @throws \Exception when the tracker gives no proper answer
     */
    public function scrape( array $infohashes, $tracker, $timeout = 2 ) {
        $this->timeout = max( 1, (int) $timeout );
        $infohashes = array_values( preg_grep( '/^[a-f0-9]{40}$/i', $infohashes ) );
        $parts = parse_url( $tracker );
        $protocol = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
        $host = isset( $parts['host'] ) ? $parts['host'] : '';

        if ( '' === $host || ! in_array( $protocol, array( 'http', 'https', 'udp' ), true ) ) {
            throw new \Exception( 'Unsupported tracker address.' );
        }
        if ( ! $infohashes || count( $infohashes ) > 64 ) {
            throw new \Exception( 'Invalid amount of valid infohashes (' . count( $infohashes ) . ').' );
        }

        $port = isset( $parts['port'] ) ? $parts['port'] : ( 'https' === $protocol ? 443 : 80 );

        if ( 'udp' === $protocol ) {
            return $this->scrape_udp( $infohashes, $host, $port );
        }

        $response = $this->http_request( $this->http_query( $infohashes, $protocol . '://' . $host . ':' . $port, $parts ), $host, $port );

        if ( ! str_starts_with( (string) $response, 'd5:filesd' ) ) {
            throw new \Exception( 'Invalid scrape response (' . $host . ':' . $port . ').' );
        }

        return $this->http_data( $response, $infohashes );
    }

    /**
     * @return string the body of the answer
     */
    abstract protected function http_request( $query, $host, $port );

    /**
     * @return \Socket connected, with the timeout set
     */
    abstract protected function udp_create_connection( $host, $port );

    protected function http_query( $infohashes, $origin, $parts ) {
        $path = isset( $parts['path'] ) ? $parts['path'] : '';
        $name = (int) strrpos( $path, '/' ) + 1;

        if ( 0 === stripos( substr( $path, $name ), 'announce' ) ) {
            $path = substr( $path, 0, $name ) . 'scrape' . substr( $path, $name + 8 );
        } elseif ( 0 !== stripos( substr( $path, $name ), 'scrape' ) ) {
            $path = ( preg_match( '/[a-z0-9]{32}/i', $path, $passkey ) ? '/' . $passkey[0] : '' ) . '/scrape';
        }

        $query = isset( $parts['query'] ) ? array( $parts['query'] ) : array();
        foreach ( $infohashes as $infohash ) {
            $query[] = 'info_hash=' . urlencode( pack( 'H*', $infohash ) );
        }

        return $origin . $path . '?' . implode( '&', $query );
    }

    private function http_data( $response, $infohashes ) {
        $torrents_data = array();

        foreach ( $infohashes as $infohash ) {
            $start = strpos( $response, '20:' . pack( 'H*', $infohash ) . 'd' );
            if ( false === $start ) {
                continue;
            }
            $data = substr( $response, $start + 24 );
            $data = substr( $data, 0, (int) strpos( $data, 'ee' ) + 1 );
            $torrents_data[ $infohash ] = array(
                'seeders'   => $this->get_information( $data, '8:completei' ),
                'completed' => $this->get_information( $data, '10:downloadedi' ),
                'leechers'  => $this->get_information( $data, '10:incompletei' ),
            );
        }

        return $torrents_data;
    }

    private function get_information( $data, $name ) {
        $start = strpos( $data, $name );
        if ( false === $start ) {
            return 0;
        }
        $start += strlen( $name );

        return (int) substr( $data, $start, strspn( $data, '0123456789', $start ) );
    }

    protected function http_header_value( $headers, $name ) {
        $value = '';
        foreach ( $headers as $line ) {
            $pos = strpos( $line, ':' );
            if ( false !== $pos && 0 === strcasecmp( trim( substr( $line, 0, $pos ) ), $name ) ) {
                $value = trim( substr( $line, $pos + 1 ) );
            }
        }

        return $value;
    }

    protected function resolve_redirect_url( $base, $location ) {
        $location = trim( $location );

        if ( preg_match( '#^https?://#i', $location ) ) {
            return $location;
        }

        $parts = parse_url( $base );
        $origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
        $path = isset( $parts['path'] ) ? $parts['path'] : '/';

        if ( str_starts_with( $location, '//' ) ) {
            return $parts['scheme'] . ':' . $location;
        }

        return str_starts_with( $location, '/' ) ? $origin . $location : $origin . substr( $path, 0, strrpos( $path, '/' ) + 1 ) . $location;
    }

    private function scrape_udp( $infohashes, $host, $port ) {
        $socket = $this->udp_create_connection( $host, $port );
        try {
            $transaction_id = $this->udp_connection_request( $socket );
            $connection_id = $this->udp_connection_response( $socket, $transaction_id, $host, $port );
            $response = $this->udp_scrape( $socket, $infohashes, $connection_id, $transaction_id, $host, $port );
        } finally {
            socket_close( $socket );
        }

        return $this->udp_scrape_data( $response, $infohashes );
    }

    private function udp_connection_request( $socket ) {
        $transaction_id = random_int( 0, 2147483647 );
        $this->udp_write( $socket, "\x00\x00\x04\x17\x27\x10\x19\x80" . pack( 'N2', 0, $transaction_id ) );

        return $transaction_id;
    }

    private function udp_connection_response( $socket, $transaction_id, $host, $port ) {
        return substr( $this->udp_read( $socket, 16, 0, $transaction_id, $host, $port ), 8, 8 );
    }

    private function udp_scrape( $socket, $infohashes, $connection_id, $transaction_id, $host, $port ) {
        $this->udp_write( $socket, $connection_id . pack( 'N2', 2, $transaction_id ) . pack( 'H*', implode( '', $infohashes ) ) );

        return $this->udp_read( $socket, 8 + 12 * count( $infohashes ), 2, $transaction_id, $host, $port );
    }

    protected function udp_write( $socket, $buffer ) {
        if ( false === @socket_write( $socket, $buffer, strlen( $buffer ) ) ) {
            throw new \Exception( "Couldn't write to socket." );
        }
    }

    private function udp_read( $socket, $length, $action, $transaction_id, $host, $port ) {
        $response = $this->udp_receive( $socket, $length );

        if ( false === $response ) {
            throw new \Exception( 'No answer (' . $host . ':' . $port . ').' );
        }

        $result = strlen( $response ) < $length ? null : unpack( 'Naction/Ntransaction_id', $response );

        if ( null === $result || $action !== $result['action'] || $transaction_id !== $result['transaction_id'] ) {
            throw new \Exception( 'Invalid scrape response (' . $host . ':' . $port . ').' );
        }

        return $response;
    }

    protected function udp_receive( $socket, $length ) {
        return @socket_read( $socket, $length );
    }

    private function udp_scrape_data( $response, $infohashes ) {
        $torrents_data = array();

        foreach ( $infohashes as $index => $infohash ) {
            $data = unpack( 'Nseeders/Ncompleted/Nleechers', $response, 8 + 12 * $index );
            if ( array_sum( $data ) > 0 ) {
                $torrents_data[ $infohash ] = $data;
            }
        }

        return $torrents_data;
    }
}
