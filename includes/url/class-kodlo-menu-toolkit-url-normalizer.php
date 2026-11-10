<?php
/**
 * Pure URL classification used before WordPress object resolution.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UrlNormalizer {
	/**
	 * Classify and normalize a URL against one WordPress installation.
	 *
	 * @param string        $url                  Candidate URL.
	 * @param string        $home_url             Site home URL.
	 * @param string        $site_url             WordPress site URL.
	 * @param array<int,string> $host_aliases      Trusted host aliases.
	 * @param array<int,string> $ignored_parameters Ignorable query parameters.
	 * @return array<string,mixed>
	 */
	public function analyze( $url, $home_url, $site_url, array $host_aliases = array(), array $ignored_parameters = array() ) {
		$url = trim( (string) $url );

		if ( '' === $url || preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
			return $this->result( 'invalid', 'invalid_url', $url );
		}

		if ( '#' === $url[0] || '?' === $url[0] ) {
			return $this->result( 'unsafe', 'anchor_or_query_only', $url );
		}

		$home = $this->parse_http_url( $home_url );
		$site = $this->parse_http_url( $site_url );

		if ( null === $home || null === $site ) {
			return $this->result( 'invalid', 'invalid_site_url', $url );
		}

		$absolute_url = $this->make_absolute( $url, $home );
		$parts        = $this->parse_http_url( $absolute_url );

		if ( null === $parts ) {
			$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
			if ( in_array( $scheme, array( 'ftp', 'ftps', 'mailto', 'sms', 'tel' ), true ) ) {
				return $this->result( 'external', 'non_http_scheme', $url );
			}

			return $this->result( 'invalid', 'invalid_url', $url );
		}

		$allowed_origins = array(
			$this->origin( $home ),
			$this->origin( $site ),
		);

		foreach ( $host_aliases as $host_alias ) {
			$alias_parts = $this->parse_alias( $host_alias, $home['scheme'] );
			if ( null !== $alias_parts ) {
				$allowed_origins[] = $this->origin( $alias_parts );
			}
		}

		$allowed_origins = array_values( array_unique( $allowed_origins ) );
		if ( ! in_array( $this->origin( $parts ), $allowed_origins, true ) ) {
			return $this->result( 'external', 'external_host', $absolute_url, $parts );
		}

		if ( $this->has_ambiguous_path_encoding( $parts['path'] ) ) {
			return $this->result( 'unsafe', 'ambiguous_path', $absolute_url, $parts );
		}

		if ( ! $this->is_inside_installation( $parts['path'], array( $home['path'], $site['path'] ) ) ) {
			return $this->result( 'external', 'outside_installation', $absolute_url, $parts );
		}

		if ( '' !== $parts['fragment'] ) {
			return $this->result( 'unsafe', 'meaningful_fragment', $absolute_url, $parts );
		}

		$query_result = $this->filter_query( $parts['query'], $ignored_parameters );
		if ( ! empty( $query_result['meaningful'] ) ) {
			return $this->result( 'unsafe', 'meaningful_query', $absolute_url, $parts );
		}

		$normalized_path = '/' . ltrim( preg_replace( '#/+#', '/', $parts['path'] ), '/' );
		if ( '/' !== $normalized_path ) {
			$normalized_path = rtrim( $normalized_path, '/' ) . '/';
		}

		// Canonicalize trusted aliases and protocol-only differences to home_url().
		$normalized_url = $home['scheme'] . '://' . $home['host'];
		if ( null !== $home['port'] && ! $this->is_default_port( $home['scheme'], $home['port'] ) ) {
			$normalized_url .= ':' . $home['port'];
		}
		$normalized_url .= $normalized_path;

		return array(
			'status'             => 'internal',
			'reason'             => '',
			'original_url'       => $url,
			'request_url'        => $absolute_url,
			'normalized_url'     => $normalized_url,
			'path'               => $normalized_path,
			'ignored_parameters' => $query_result['ignored'],
			'parts'              => $parts,
		);
	}

	/**
	 * @param string              $status Status.
	 * @param string              $reason Reason code.
	 * @param string              $url    URL.
	 * @param array<string,mixed> $parts  Parsed parts.
	 * @return array<string,mixed>
	 */
	private function result( $status, $reason, $url, array $parts = array() ) {
		return array(
			'status'         => $status,
			'reason'         => $reason,
			'original_url'   => $url,
			'normalized_url' => $url,
			'parts'          => $parts,
		);
	}

	/**
	 * @param string $url URL.
	 * @return array<string,mixed>|null
	 */
	private function parse_http_url( $url ) {
		$parts = @parse_url( $url );

		if ( ! is_array( $parts ) ) {
			return null;
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( rtrim( $parts['host'], '.' ) ) : '';

		if (
			! in_array( $scheme, array( 'http', 'https' ), true )
			|| '' === $host
			|| isset( $parts['user'] )
			|| isset( $parts['pass'] )
		) {
			return null;
		}

		return array(
			'scheme'   => $scheme,
			'host'     => $host,
			'port'     => isset( $parts['port'] ) ? (int) $parts['port'] : null,
			'path'     => isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/',
			'query'    => isset( $parts['query'] ) ? $parts['query'] : '',
			'fragment' => isset( $parts['fragment'] ) ? $parts['fragment'] : '',
		);
	}

	/**
	 * @param string              $url  Candidate URL.
	 * @param array<string,mixed> $home Parsed home URL.
	 * @return string
	 */
	private function make_absolute( $url, array $home ) {
		if ( 0 === strpos( $url, '//' ) ) {
			return $home['scheme'] . ':' . $url;
		}

		if ( '/' === $url[0] ) {
			$origin = $home['scheme'] . '://' . $home['host'];
			if ( null !== $home['port'] && ! $this->is_default_port( $home['scheme'], $home['port'] ) ) {
				$origin .= ':' . $home['port'];
			}

			return $origin . $url;
		}

		return $url;
	}

	/**
	 * @param string $alias          Host or URL alias.
	 * @param string $default_scheme Default scheme.
	 * @return array<string,mixed>|null
	 */
	private function parse_alias( $alias, $default_scheme ) {
		$alias = trim( strtolower( $alias ) );
		if ( '' === $alias ) {
			return null;
		}

		if ( false === strpos( $alias, '://' ) ) {
			$alias = $default_scheme . '://' . $alias;
		}

		return $this->parse_http_url( $alias );
	}

	/**
	 * @param array<string,mixed> $parts URL parts.
	 * @return string
	 */
	private function origin( array $parts ) {
		$port = null === $parts['port'] || $this->is_default_port( $parts['scheme'], $parts['port'] )
			? ''
			: ':' . $parts['port'];

		return $parts['host'] . $port;
	}

	/**
	 * @param string            $path       Candidate path.
	 * @param array<int,string> $base_paths Installation base paths.
	 * @return bool
	 */
	private function is_inside_installation( $path, array $base_paths ) {
		$path = '/' . ltrim( preg_replace( '#/+#', '/', $path ), '/' );

		foreach ( $base_paths as $base_path ) {
			$base_path = '/' . trim( preg_replace( '#/+#', '/', $base_path ), '/' );
			if ( '/' === $base_path || $path === $base_path || 0 === strpos( $path, rtrim( $base_path, '/' ) . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string            $query              Query string.
	 * @param array<int,string> $ignored_parameters Ignorable parameters.
	 * @return array<string,array<int,string>>
	 */
	private function filter_query( $query, array $ignored_parameters ) {
		$ignored_parameters = array_map( 'strtolower', $ignored_parameters );
		$ignored             = array();
		$meaningful          = array();

		if ( '' === $query ) {
			return array(
				'ignored'    => $ignored,
				'meaningful' => $meaningful,
			);
		}

		foreach ( explode( '&', $query ) as $pair ) {
			$key = strtolower( rawurldecode( explode( '=', $pair, 2 )[0] ) );
			if ( in_array( $key, $ignored_parameters, true ) ) {
				$ignored[] = $key;
			} else {
				$meaningful[] = $key;
			}
		}

		return array(
			'ignored'    => array_values( array_unique( $ignored ) ),
			'meaningful' => array_values( array_unique( $meaningful ) ),
		);
	}

	/**
	 * Reject path forms whose browser/server normalization could cross a site boundary.
	 *
	 * @param string $path URL path.
	 * @return bool
	 */
	private function has_ambiguous_path_encoding( $path ) {
		if ( false !== strpos( $path, '\\' ) || preg_match( '/%(?:2f|5c)/i', $path ) ) {
			return true;
		}

		foreach ( explode( '/', $path ) as $segment ) {
			$decoded_segment = rawurldecode( $segment );
			if ( '.' === $decoded_segment || '..' === $decoded_segment ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $scheme Scheme.
	 * @param int    $port   Port.
	 * @return bool
	 */
	private function is_default_port( $scheme, $port ) {
		return ( 'http' === $scheme && 80 === (int) $port ) || ( 'https' === $scheme && 443 === (int) $port );
	}
}
