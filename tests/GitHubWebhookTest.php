<?php
	use KrameWork\HTTP\GitHubWebhook;

	require_once(__DIR__ . '/../src/HTTP/GitHubWebhook.php');

	class GitHubWebhookTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that verify() accepts a GitHub signature, which has the 'sha256=' prefix.
		 */
		public function testVerifyAcceptsGitHubSignature() {
			$webhook = new GitHubWebhook('secret');
			$this->assertTrue($webhook->verify('{"a":1}', 'sha256=' . hash_hmac('sha256', '{"a":1}', 'secret')));
		}

		/**
		 * Test that getBranch() keeps slashes in the branch name.
		 */
		public function testGetBranchKeepsSlashes() {
			$this->assertSame('feature/foo', GitHubWebhook::getBranch((object) ['ref' => 'refs/heads/feature/foo']));
		}

		/**
		 * Test that getBranch() returns null for a tag ref, so a tag cannot match a branch name.
		 */
		public function testGetBranchIgnoresTags() {
			$this->assertNull(GitHubWebhook::getBranch((object) ['ref' => 'refs/tags/main']));
		}
	}
