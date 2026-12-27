<?php
/**
 * Generic frontend browser markup; no user-specific data is embedded.
 *
 * @package AHX\DMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="ahx-dms-browser" aria-label="<?php esc_attr_e( 'Document archive', 'ahx-wp-dms' ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
	<p class="ahx-dms-status" role="status" aria-live="polite"><?php esc_html_e( 'Loading document archive...', 'ahx-wp-dms' ); ?></p>
	<noscript><p><?php esc_html_e( 'JavaScript is required for the document archive.', 'ahx-wp-dms' ); ?></p></noscript>
	<div class="ahx-dms-content" hidden>
		<div class="ahx-dms-layout">
			<div class="ahx-sidebar">
				<aside>
					<h3><?php esc_html_e( 'Folders', 'ahx-wp-dms' ); ?></h3>
					<button type="button" class="ahx-all"><?php esc_html_e( 'All documents', 'ahx-wp-dms' ); ?></button>
					<button type="button" class="ahx-emails"><?php esc_html_e( 'E-mail archive', 'ahx-wp-dms' ); ?></button>
					<nav class="ahx-folders" aria-label="<?php esc_attr_e( 'Folders', 'ahx-wp-dms' ); ?>"></nav>
					<p class="ahx-folder-feedback" role="status"></p>
					<details class="ahx-folder-actions" hidden>
						<summary><?php esc_html_e( 'Folder actions', 'ahx-wp-dms' ); ?></summary>
						<form class="ahx-create-folder">
							<label><?php esc_html_e( 'New folder name', 'ahx-wp-dms' ); ?> <span aria-hidden="true"> *</span> <input name="name" required maxlength="200"></label>
							<button type="submit"><?php esc_html_e( 'Create in selected folder', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<form class="ahx-rename-folder">
							<label><?php esc_html_e( 'Rename selected folder', 'ahx-wp-dms' ); ?> <span aria-hidden="true"> *</span> <input name="name" required maxlength="200"></label>
							<button type="submit"><?php esc_html_e( 'Rename', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<button type="button" class="ahx-delete-folder" hidden><?php esc_html_e( 'Delete selected empty folder', 'ahx-wp-dms' ); ?></button>
					</details>
				</aside>
				<p class="ahx-required-legend"><?php esc_html_e( '* Required field', 'ahx-wp-dms' ); ?></p>
			</div>
			<div class="ahx-dms-main">
				<h3 class="ahx-heading" tabindex="-1"><?php esc_html_e( 'All documents', 'ahx-wp-dms' ); ?></h3>
				<a class="ahx-personal-mail" href="<?php echo esc_url( admin_url( 'admin.php?page=ahx-dms-personal-mail' ) ); ?>" hidden><?php esc_html_e( 'Personal mailbox', 'ahx-wp-dms' ); ?></a>
				<form class="ahx-search">
					<label class="ahx-search-query"><span class="ahx-search-label"><?php esc_html_e( 'Search documents', 'ahx-wp-dms' ); ?></span> <input name="q" type="search"></label>
					<button type="submit"><?php esc_html_e( 'Search', 'ahx-wp-dms' ); ?></button>
					<details class="ahx-filter-options">
						<summary><?php esc_html_e( 'More filters', 'ahx-wp-dms' ); ?></summary>
						<div class="ahx-filter-grid">
							<label><?php esc_html_e( 'Category', 'ahx-wp-dms' ); ?> <select name="category"><option value="0"><?php esc_html_e( 'All', 'ahx-wp-dms' ); ?></option></select></label>
							<label><?php esc_html_e( 'Tag', 'ahx-wp-dms' ); ?> <select name="tag"><option value="0"><?php esc_html_e( 'All', 'ahx-wp-dms' ); ?></option></select></label>
							<label><?php esc_html_e( 'Correspondent', 'ahx-wp-dms' ); ?> <select name="correspondent"><option value="0"><?php esc_html_e( 'All', 'ahx-wp-dms' ); ?></option></select></label>
							<label><?php esc_html_e( 'Assigned to a folder', 'ahx-wp-dms' ); ?>
								<select name="folder_assignment">
									<option value="all"><?php esc_html_e( 'All', 'ahx-wp-dms' ); ?></option>
									<option value="assigned"><?php esc_html_e( 'Yes', 'ahx-wp-dms' ); ?></option>
									<option value="unassigned"><?php esc_html_e( 'No', 'ahx-wp-dms' ); ?></option>
								</select>
							</label>
						</div>
					</details>
					<div class="ahx-active-filters" role="status"></div>
					<button type="button" class="ahx-reset-filters"><?php esc_html_e( 'Reset filters', 'ahx-wp-dms' ); ?></button>
				</form>
				<details class="ahx-upload-panel" hidden>
					<summary><?php esc_html_e( 'Upload document', 'ahx-wp-dms' ); ?></summary>
					<form class="ahx-upload">
						<label><?php esc_html_e( 'File', 'ahx-wp-dms' ); ?> <span aria-hidden="true"> *</span> <input name="file" type="file" required></label>
						<label><?php esc_html_e( 'Document visibility', 'ahx-wp-dms' ); ?>
							<select name="visibility">
								<option value="shared"><?php esc_html_e( 'Shared with DMS users', 'ahx-wp-dms' ); ?></option>
								<option value="private"><?php esc_html_e( 'Private to me and site administrators', 'ahx-wp-dms' ); ?></option>
							</select>
						</label>
						<button type="submit"><?php esc_html_e( 'Upload', 'ahx-wp-dms' ); ?></button>
						<p class="ahx-feedback" role="status"></p>
					</form>
				</details>
				<p class="ahx-list-feedback" role="status"></p>
				<p class="ahx-list-loading" role="status" hidden><?php esc_html_e( 'Loading documents...', 'ahx-wp-dms' ); ?></p>
				<ul class="ahx-documents" aria-busy="false"></ul>
				<div class="ahx-pagination">
					<button type="button" class="ahx-previous"><?php esc_html_e( 'Previous page', 'ahx-wp-dms' ); ?></button>
					<span class="ahx-page"></span>
					<button type="button" class="ahx-next"><?php esc_html_e( 'Next page', 'ahx-wp-dms' ); ?></button>
				</div>
				<section class="ahx-details" hidden>
					<h3 class="ahx-details-title" tabindex="-1"><?php esc_html_e( 'Document details', 'ahx-wp-dms' ); ?></h3>
					<div class="ahx-mobile-nav">
						<button type="button" class="ahx-go-list"><?php esc_html_e( 'Back to document list', 'ahx-wp-dms' ); ?></button>
						<button type="button" class="ahx-go-preview"><?php esc_html_e( 'Go to preview', 'ahx-wp-dms' ); ?></button>
					</div>
					<a class="ahx-download" hidden><?php esc_html_e( 'Download document', 'ahx-wp-dms' ); ?></a>
					<button type="button" class="ahx-original-email" hidden><?php esc_html_e( 'Original e-mail', 'ahx-wp-dms' ); ?></button>
					<button type="button" class="ahx-return-document" hidden><?php esc_html_e( 'Back to document', 'ahx-wp-dms' ); ?></button>
					<button type="button" class="ahx-trash-document" hidden><?php esc_html_e( 'Move document to trash', 'ahx-wp-dms' ); ?></button>
					<p class="ahx-details-feedback" role="status"></p>
					<details class="ahx-metadata-panel">
						<summary><?php esc_html_e( 'Metadata', 'ahx-wp-dms' ); ?></summary>
						<form class="ahx-edit">
							<label><?php esc_html_e( 'Document type', 'ahx-wp-dms' ); ?> <select name="document_type"><option value=""><?php esc_html_e( 'Not assigned', 'ahx-wp-dms' ); ?></option></select></label>
							<p class="ahx-type-automatic-title" hidden><?php esc_html_e( 'The title is generated automatically when saving.', 'ahx-wp-dms' ); ?></p>
							<label data-type-field="title"><?php esc_html_e( 'Title', 'ahx-wp-dms' ); ?> <input name="title"></label>
							<label data-type-field="doc_date"><?php esc_html_e( 'Document date', 'ahx-wp-dms' ); ?> <input name="doc_date" type="date"></label>
							<label data-type-field="reference"><?php esc_html_e( 'Reference', 'ahx-wp-dms' ); ?> <input name="reference"></label>
							<label data-type-field="amount"><?php esc_html_e( 'Amount', 'ahx-wp-dms' ); ?> <input name="amount" inputmode="decimal" pattern="-?[0-9]+([.,][0-9]+)?"></label>
							<label data-type-field="currency"><?php esc_html_e( 'Currency', 'ahx-wp-dms' ); ?> <input name="currency" maxlength="3" pattern="[A-Za-z]{3}"></label>
							<label data-type-field="due_date"><?php esc_html_e( 'Due / follow-up date', 'ahx-wp-dms' ); ?> <input name="due_date" type="date"></label>
							<label data-type-field="notes" class="ahx-notes-label"><?php esc_html_e( 'Notes', 'ahx-wp-dms' ); ?> <textarea name="notes"></textarea></label>
							<label class="ahx-retention" hidden><?php esc_html_e( 'Retention until', 'ahx-wp-dms' ); ?> <input name="retention_until" type="date"></label>
							<div class="ahx-important-fields"></div>
							<details class="ahx-custom-fields-panel">
								<summary><?php esc_html_e( 'Additional fields', 'ahx-wp-dms' ); ?></summary>
								<div class="ahx-custom-fields"></div>
							</details>
							<button type="submit"><?php esc_html_e( 'Save metadata', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
					</details>
					<details class="ahx-assignment-panel">
						<summary><?php esc_html_e( 'Categories, tags and folder assignments', 'ahx-wp-dms' ); ?></summary>
						<p><?php esc_html_e( 'Select existing terms. New correspondents can be added here; manage categories and tags in the administration area.', 'ahx-wp-dms' ); ?></p>
						<form class="ahx-term-edit" data-kind="category" aria-label="<?php esc_attr_e( 'Category assignments', 'ahx-wp-dms' ); ?>">
							<fieldset><legend><?php esc_html_e( 'Categories', 'ahx-wp-dms' ); ?></legend><div class="ahx-term-options"></div></fieldset>
							<button type="submit"><?php esc_html_e( 'Save assignments', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<form class="ahx-term-edit" data-kind="tag" aria-label="<?php esc_attr_e( 'Tag assignments', 'ahx-wp-dms' ); ?>">
							<fieldset><legend><?php esc_html_e( 'Tags', 'ahx-wp-dms' ); ?></legend><div class="ahx-term-options"></div></fieldset>
							<button type="submit"><?php esc_html_e( 'Save assignments', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<form class="ahx-term-edit" data-kind="correspondent" aria-label="<?php esc_attr_e( 'Correspondent assignments', 'ahx-wp-dms' ); ?>">
							<fieldset><legend><?php esc_html_e( 'Correspondents', 'ahx-wp-dms' ); ?></legend><div class="ahx-term-options"></div></fieldset>
							<label><?php esc_html_e( 'Add correspondent by name', 'ahx-wp-dms' ); ?> <span><?php esc_html_e( '(Shared documents only)', 'ahx-wp-dms' ); ?></span> <input name="new_correspondent" maxlength="200" autocomplete="off"></label>
							<button type="submit"><?php esc_html_e( 'Save assignments', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<form class="ahx-primary-edit">
							<label><?php esc_html_e( 'Primary correspondent', 'ahx-wp-dms' ); ?> <select name="primary" disabled><option value="0"><?php esc_html_e( 'Not assigned', 'ahx-wp-dms' ); ?></option></select></label>
							<p><?php esc_html_e( 'Save correspondent assignments first. Change or clear the primary correspondent before removing its assignment.', 'ahx-wp-dms' ); ?></p>
							<button type="submit" disabled><?php esc_html_e( 'Save primary correspondent', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</form>
						<div class="ahx-assignment" hidden>
							<label><?php esc_html_e( 'Add to folder', 'ahx-wp-dms' ); ?> <select class="ahx-target"></select></label>
							<button type="button" class="ahx-link"><?php esc_html_e( 'Add assignment', 'ahx-wp-dms' ); ?></button>
							<button type="button" class="ahx-unlink"><?php esc_html_e( 'Remove from selected folder', 'ahx-wp-dms' ); ?></button>
							<p class="ahx-feedback" role="status"></p>
						</div>
					</details>
				</section>
			</div>
			<section class="ahx-preview-panel" aria-label="<?php esc_attr_e( 'Document preview', 'ahx-wp-dms' ); ?>">
				<h3 tabindex="-1"><?php esc_html_e( 'Document preview', 'ahx-wp-dms' ); ?></h3>
				<div class="ahx-mobile-nav ahx-preview-nav" hidden>
					<button type="button" class="ahx-go-list"><?php esc_html_e( 'Back to document list', 'ahx-wp-dms' ); ?></button>
					<button type="button" class="ahx-go-details"><?php esc_html_e( 'Go to document details', 'ahx-wp-dms' ); ?></button>
				</div>
				<p class="ahx-preview-title" hidden></p>
				<p class="ahx-preview-message" role="status"><?php esc_html_e( 'Select a document to view its preview.', 'ahx-wp-dms' ); ?></p>
				<iframe class="ahx-preview" title="<?php esc_attr_e( 'Document preview', 'ahx-wp-dms' ); ?>" sandbox hidden></iframe>
			</section>
		</div>
	</div>
	<div class="ahx-strings" hidden
		data-all="<?php esc_attr_e( 'All documents', 'ahx-wp-dms' ); ?>"
		data-emails="<?php esc_attr_e( 'E-mail archive', 'ahx-wp-dms' ); ?>"
		<?php /* translators: %s: folder name. */ ?>
		data-subfolders="<?php esc_attr_e( 'Subfolders of %s', 'ahx-wp-dms' ); ?>"
		data-search-documents="<?php esc_attr_e( 'Search documents', 'ahx-wp-dms' ); ?>"
		data-search-emails="<?php esc_attr_e( 'Search archived e-mails', 'ahx-wp-dms' ); ?>"
		data-preview-select="<?php esc_attr_e( 'Select a document to view its preview.', 'ahx-wp-dms' ); ?>"
		data-preview-unavailable="<?php esc_attr_e( 'No preview is available for this document.', 'ahx-wp-dms' ); ?>"
		data-preview-invalid="<?php esc_attr_e( 'The preview address is invalid. Reload the page and try again.', 'ahx-wp-dms' ); ?>"
		data-preview-loading="<?php esc_attr_e( 'Loading preview...', 'ahx-wp-dms' ); ?>"
		data-preview-failed="<?php esc_attr_e( 'The preview could not be loaded. Please reload the page and try again.', 'ahx-wp-dms' ); ?>"
		data-type-missing="<?php esc_attr_e( 'Unavailable document type:', 'ahx-wp-dms' ); ?>"
		data-empty="<?php esc_attr_e( 'No documents found.', 'ahx-wp-dms' ); ?>"
		data-saved="<?php esc_attr_e( 'Saved.', 'ahx-wp-dms' ); ?>"
		data-failed="<?php esc_attr_e( 'The request failed. Please try again.', 'ahx-wp-dms' ); ?>"
		data-upload-partial="<?php esc_attr_e( 'The document was uploaded, but the folder assignment or its confirmation failed. Check the folder or All documents before retrying; do not upload it again.', 'ahx-wp-dms' ); ?>"
		data-upload-uncertain="<?php esc_attr_e( 'The upload result is uncertain. Check All documents before attempting another upload.', 'ahx-wp-dms' ); ?>"
		data-folder-required="<?php esc_attr_e( 'Select a folder first.', 'ahx-wp-dms' ); ?>"
		data-terms-stale="<?php esc_attr_e( 'Some assigned terms are missing from the list. Reload the page before changing these assignments.', 'ahx-wp-dms' ); ?>"
		data-upload-permission="<?php esc_attr_e( 'You cannot assign documents to folders. Select All documents before uploading.', 'ahx-wp-dms' ); ?>"
		data-document-id="<?php esc_attr_e( 'Document ID:', 'ahx-wp-dms' ); ?>"
		data-duplicate="<?php esc_attr_e( 'Possible duplicate of document IDs:', 'ahx-wp-dms' ); ?>"
		data-unsaved="<?php esc_attr_e( 'There are unsaved changes. Discard them?', 'ahx-wp-dms' ); ?>"
		data-saving="<?php esc_attr_e( 'Please wait until saving is complete.', 'ahx-wp-dms' ); ?>"
		data-hidden-changes="<?php esc_attr_e( 'Changes in hidden fields were not saved. Switch back to their document type to review them.', 'ahx-wp-dms' ); ?>"
		data-active-filters="<?php esc_attr_e( 'Active filters:', 'ahx-wp-dms' ); ?>"
		data-no-filters="<?php esc_attr_e( 'No active filters.', 'ahx-wp-dms' ); ?>"
		data-date="<?php esc_attr_e( 'Document date', 'ahx-wp-dms' ); ?>"
		data-correspondent="<?php esc_attr_e( 'Correspondent', 'ahx-wp-dms' ); ?>"
		data-primary-unavailable="<?php esc_attr_e( 'The previously selected correspondent is no longer assigned. Select an assigned correspondent or save Not assigned.', 'ahx-wp-dms' ); ?>"
		data-document-type="<?php esc_attr_e( 'Document type', 'ahx-wp-dms' ); ?>"
		data-delete-confirm="<?php esc_attr_e( 'Delete this empty folder?', 'ahx-wp-dms' ); ?>"
		data-trash-document-label="<?php esc_attr_e( 'Move document to trash', 'ahx-wp-dms' ); ?>"
		data-trash-email-label="<?php esc_attr_e( 'Move e-mail to trash', 'ahx-wp-dms' ); ?>"
		data-trash-document-confirm="<?php esc_attr_e( 'Move this document to the trash? Other documents and messages on the mail server are not affected.', 'ahx-wp-dms' ); ?>"
		data-trash-document-success="<?php esc_attr_e( 'The document was moved to the trash.', 'ahx-wp-dms' ); ?>"
		data-trash-document-uncertain="<?php esc_attr_e( 'The document could not be moved to the trash, or the result is uncertain. Check the trash before retrying.', 'ahx-wp-dms' ); ?>"
		data-trash-email-confirm="<?php esc_attr_e( 'Move this archived e-mail to the trash? Its attachments will remain in the DMS. The message on the mail server is not affected.', 'ahx-wp-dms' ); ?>"
		data-trash-email-success="<?php esc_attr_e( 'The e-mail was moved to the trash. Its attachments remain in the DMS.', 'ahx-wp-dms' ); ?>"
		data-trash-email-uncertain="<?php esc_attr_e( 'The e-mail could not be moved to the trash, or the result is uncertain. Check the trash before retrying.', 'ahx-wp-dms' ); ?>"
		data-page="<?php esc_attr_e( 'Page', 'ahx-wp-dms' ); ?>"></div>
</section>
