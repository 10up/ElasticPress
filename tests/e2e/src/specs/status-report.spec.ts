import { test, expect } from '../fixtures.js';
import { goToAdminPage, isEpIo, wpCliEval } from '../utils.js';

test.describe('Status Report', { tag: '@group1' }, () => {
	test.beforeEach(async ({ loggedInPage }) => {
		await goToAdminPage(loggedInPage, '/admin.php?page=elasticpress-status-report');
	});

	test('should handle AJAX report generation and button states', async ({ loggedInPage }) => {
		// Check for notice component
		await expect(
			loggedInPage
				.locator('#indexable')
				.locator('xpath=../..')
				.locator('.components-notice__content'),
		).toBeVisible();

		// Verify buttons are not disabled by default
		await expect(loggedInPage.locator('#download-report')).not.toBeDisabled();
		await expect(loggedInPage.locator('#copy-report')).not.toBeDisabled();
		await expect(loggedInPage.locator('#generate-full-report')).not.toBeDisabled();

		// Click generate report button
		await loggedInPage.locator('#generate-full-report').click();

		// Verify generate button is disabled after click
		await expect(loggedInPage.locator('#generate-full-report')).toBeDisabled();

		// Verify notice is removed after report generation
		await expect(
			loggedInPage
				.locator('#indexable')
				.locator('xpath=../..')
				.locator('.components-notice__content'),
		).not.toBeVisible();

		// Verify button text changes
		await expect(loggedInPage.locator('#download-report')).toHaveText(
			'Download full status report',
		);
		await expect(loggedInPage.locator('#copy-report')).toHaveText(
			'Copy full status report to clipboard',
		);

		if (!isEpIo()) {
			return;
		}

		// Verify if the ElasticPress.io message is visible
		await expect(
			loggedInPage
				.locator('.components-notice__content')
				.getByText('Testing message', { exact: true }),
		).toBeVisible();

		// Until we expose the available services, we simply check the endpoint returned data
		const endpointStatusResult = loggedInPage
			.locator('.ep-query-url', { hasText: 'elasticpress.io/endpoint-status' })
			.locator('..')
			.locator('.ep-query-result');

		await expect(endpointStatusResult).toContainText('"message": "Testing message"');
		await expect(endpointStatusResult).toContainText(
			`"availableServices": {
        "vectorEmbeddings": false
    }`,
		);
	});

	test('should render stored values as text', async ({ loggedInPage }) => {
		const payload = '<iframe srcdoc="<script>parent.epStatusReportXss = 1;</script>"></iframe>';

		// Stored directly, as the REST API now rejects it.
		await wpCliEval(`
			$features = get_option( 'ep_feature_settings', [] );
			$features['search']['synonyms_editor_mode'] = '${payload}';
			update_option( 'ep_feature_settings', $features );
		`);

		try {
			await goToAdminPage(loggedInPage, '/admin.php?page=elasticpress-status-report');

			await loggedInPage
				.locator('#features')
				.locator('xpath=../..')
				.getByRole('button', { name: 'Post Search' })
				.click();

			await expect(loggedInPage.getByText(payload, { exact: true })).toBeVisible();
			await expect(loggedInPage.locator('.ep-status-report iframe')).toHaveCount(0);
			expect(
				await loggedInPage.evaluate(() => (window as any).epStatusReportXss),
			).toBeUndefined();
		} finally {
			await wpCliEval(`
				$features = get_option( 'ep_feature_settings', [] );
				$features['search']['synonyms_editor_mode'] = 'simple';
				update_option( 'ep_feature_settings', $features );
			`);
		}
	});
});
