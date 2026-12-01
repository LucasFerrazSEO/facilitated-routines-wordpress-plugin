<?php
/**
 * AI agents and AI sites known by the plugin.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Bots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Names come from the documentation of each operator, read on 2026-11-29.
 * An agent has a list of addresses only when its operator publishes one for it.
 */
class Signatures {

	/**
	 * Agents by token of the user agent.
	 *
	 * @return array<string, array{operator:string, platform:string, ranges:string|string[]}>
	 */
	public static function bots() {
		$known = array();
		foreach ( self::known() as $token => $row ) {
			$known[ $token ] = array(
				'operator' => $row[0],
				'platform' => $row[1],
				'ranges'   => $row[2],
			);
		}

		/**
		 * Filters the AI agents. Each item, by token of the user agent, takes 'operator',
		 * 'platform' and 'ranges' (an array of CIDR blocks; empty when there is no official list).
		 *
		 * @param array $known Agents.
		 */
		$bots = apply_filters( 'faciro_bot_signatures', $known );
		if ( ! is_array( $bots ) ) {
			return $known;
		}

		$clean = array();
		foreach ( $bots as $token => $bot ) {
			if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9._-]{2,59}$/', $token ) || ! is_array( $bot ) ) {
				continue;
			}
			$ranges = isset( $bot['ranges'] ) ? $bot['ranges'] : '';
			if ( is_string( $ranges ) && ! preg_match( '/^[a-z0-9-]*$/', $ranges ) ) {
				$ranges = '';
			}
			$clean[ $token ] = array(
				'operator' => isset( $bot['operator'] ) && is_string( $bot['operator'] ) ? $bot['operator'] : '',
				'platform' => isset( $bot['platform'] ) && is_string( $bot['platform'] ) ? substr( sanitize_key( $bot['platform'] ), 0, 50 ) : 'other',
				'ranges'   => is_array( $ranges ) ? array_values( array_filter( $ranges, 'is_string' ) ) : ( is_string( $ranges ) ? $ranges : '' ),
			);
		}
		return $clean;
	}

	/**
	 * Token, then operator, platform and file in ranges/.
	 *
	 * @return array<string, string[]>
	 */
	private static function known() {
		return array(
			'GPTBot'                => array( 'OpenAI', 'chatgpt', 'gptbot' ),
			'OAI-SearchBot'         => array( 'OpenAI', 'chatgpt', 'oai-searchbot' ),
			'OAI-AdsBot'            => array( 'OpenAI', 'chatgpt', 'oai-adsbot' ),
			'ChatGPT-User'          => array( 'OpenAI', 'chatgpt', 'chatgpt-user' ),
			'ClaudeBot'             => array( 'Anthropic', 'claude', 'anthropic' ),
			'Claude-User'           => array( 'Anthropic', 'claude', 'anthropic' ),
			'Claude-SearchBot'      => array( 'Anthropic', 'claude', 'anthropic' ),
			'PerplexityBot'         => array( 'Perplexity', 'perplexity', 'perplexitybot' ),
			'Perplexity-User'       => array( 'Perplexity', 'perplexity', 'perplexity-user' ),
			'Google-CloudVertexBot' => array( 'Google', 'gemini', 'google-common' ),
			'Google-Agent'          => array( 'Google', 'gemini', 'google-agents' ),
			'Google-GeminiNotebook' => array( 'Google', 'gemini', '' ),
			'Google-NotebookLM'     => array( 'Google', 'gemini', '' ),
			'Applebot'              => array( 'Apple', 'apple', 'applebot' ),
			'Amazonbot'             => array( 'Amazon', 'amazon', 'amazonbot' ),
			'Amzn-SearchBot'        => array( 'Amazon', 'amazon', 'amzn-searchbot' ),
			'Amzn-User'             => array( 'Amazon', 'amazon', 'amzn-user' ),
			'MistralAI-User'        => array( 'Mistral AI', 'mistral', 'mistralai-user' ),
			'MistralAI-Index'       => array( 'Mistral AI', 'mistral', 'mistralai-index' ),
			'MistralAI-Training'    => array( 'Mistral AI', 'mistral', '' ),
			'DuckAssistBot'         => array( 'DuckDuckGo', 'duckduckgo', 'duckassistbot' ),
			'CCBot'                 => array( 'Common Crawl', 'commoncrawl', 'ccbot' ),
			'meta-externalagent'    => array( 'Meta', 'meta', '' ),
			'meta-externalfetcher'  => array( 'Meta', 'meta', '' ),
			'meta-webindexer'       => array( 'Meta', 'meta', '' ),
			'Bytespider'            => array( 'ByteDance', 'bytedance', '' ),
		);
	}

	/**
	 * Sites that send people, by exact host. www. is accepted in all of them.
	 *
	 * @return array<string, string>
	 */
	public static function hosts() {
		return array(
			'chatgpt.com'           => 'chatgpt',
			'chat.openai.com'       => 'chatgpt',
			'gemini.google.com'     => 'gemini',
			'bard.google.com'       => 'gemini',
			'claude.ai'             => 'claude',
			'copilot.microsoft.com' => 'copilot',
			'perplexity.ai'         => 'perplexity',
			'you.com'               => 'you',
			'poe.com'               => 'poe',
			'character.ai'          => 'character_ai',
		);
	}

	/**
	 * Android applications that send people, as the browser names them.
	 *
	 * @return array<string, string>
	 */
	public static function apps() {
		return array(
			'com.openai.chatgpt'           => 'chatgpt',
			'com.google.android.apps.bard' => 'gemini',
			'com.anthropic.claude'         => 'claude',
			'com.microsoft.copilot'        => 'copilot',
			'ai.perplexity.app.android'    => 'perplexity',
		);
	}

	/**
	 * Name shown for a platform.
	 *
	 * @param string $platform Platform.
	 * @return string
	 */
	public static function label( $platform ) {
		$names = array(
			'chatgpt'      => 'ChatGPT',
			'gemini'       => 'Gemini',
			'claude'       => 'Claude',
			'copilot'      => 'Copilot',
			'perplexity'   => 'Perplexity',
			'you'          => 'You.com',
			'poe'          => 'Poe',
			'character_ai' => 'Character.AI',
		);
		return isset( $names[ $platform ] ) ? $names[ $platform ] : ucfirst( $platform );
	}
}
