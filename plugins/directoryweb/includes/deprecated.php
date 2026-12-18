<?php
/**
 * Old function names that code outside DirectoryWeb called (the playground checks in tools/playground), kept as
 * one-line wrappers so those callers keep working. New code calls the new names (design-system/variations/v2-saas-software/directoryweb/RENAMES.md).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @deprecated 1.7.0 Use directoryweb_section_settings_claim_status(). */
function directoryweb_claim_status_card(): void { directoryweb_section_settings_claim_status(); } // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- a one-line wrapper

/** @deprecated 1.7.0 Use directoryweb_section_claims_review(). @param int $entry_id The claim entry. */
function directoryweb_claim_review_screen( $entry_id ) { directoryweb_section_claims_review( $entry_id ); } // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- a one-line wrapper
