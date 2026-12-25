<?php

namespace ForumForge\DevKit\Demo;

use XF\Entity\Attachment;
use XF\Entity\Forum;
use XF\Entity\Thread;
use XF\Entity\User;
use XF\FileWrapper;

/**
 * Adds example content, and removes exactly what it added.
 */
class Filler
{
	const MAX = ['members' => 50, 'threads' => 200, 'replies' => 30];

	protected $app;
	protected $db;

	public function __construct(\XF\App $app)
	{
		$this->app = $app;
		$this->db = $app->db();
	}

	/** @return int[] content type => number of items that were added and still exist */
	public static function counts(): array
	{
		return \XF::db()->fetchPairs('SELECT content_type, COUNT(*) FROM xf_ffdk_demo GROUP BY content_type');
	}

	public function ids(string $type): array
	{
		return $this->db->fetchAllColumn('SELECT content_id FROM xf_ffdk_demo WHERE content_type = ? ORDER BY content_id', $type);
	}

	protected function remember(string $type, int $id): void
	{
		$this->db->insert('xf_ffdk_demo', ['content_type' => $type, 'content_id' => $id], false, false, 'IGNORE');
	}

	protected function forget(string $type, int $id): void
	{
		$this->db->delete('xf_ffdk_demo', 'content_type = ? AND content_id = ?', [$type, $id]);
	}

	/**
	 * Runs something as if it were another time, so that the content isn't all from today.
	 * The dates of entities have to be set as well: XenForo works their defaults out only once.
	 */
	protected function at(int $time, \Closure $do)
	{
		$now = \XF::$time;
		\XF::$time = $time;
		try
		{
			return $do();
		}
		finally
		{
			\XF::$time = $now;
		}
	}

	// ------------------------------------------------------------ adding

	/** @return bool false when there are no names left */
	public function addMember(bool $picture): bool
	{
		$taken = array_map('strtolower', $this->db->fetchAllColumn('SELECT username FROM xf_user WHERE username IN (' . $this->db->quote(Content::NAMES) . ')'));
		$free = array_values(array_filter(Content::NAMES, fn($name) => !in_array(strtolower($name), $taken, true)));
		if (!$free)
		{
			return false;
		}
		$name = $free[0];
		$seed = crc32($name);

		$user = $this->at(\XF::$time - 86400 * (90 + $seed % 700), function () use ($name, $seed)
		{
			/** @var User $user */
			$user = $this->app->repository('XF:User')->setupBaseUser();
			$user->setOption('admin_edit', true);
			// example.com can't receive email
			$user->bulkSet([
				'username' => $name,
				'email' => 'demo-' . substr(md5($name . \XF::generateRandomString(10)), 0, 12) . '@example.com',
				'user_state' => 'valid',
				'register_date' => \XF::$time,
			]);
			$user->getRelationOrDefault('Auth')->setNoPassword();
			$user->Option->bulkSet(['receive_admin_email' => false]);
			$user->Profile->location = Content::LOCATIONS[$seed % count(Content::LOCATIONS)];
			$user->save();
			return $user;
		});
		$this->remember('user', $user->user_id);
		$user->fastUpdate('last_activity', \XF::$time - $seed % 200000);

		if ($picture && $seed % 5)
		{
			/** @var \XF\Service\User\Avatar $avatar */
			$avatar = $this->app->service('XF:User\Avatar', $user);
			$avatar->logIp(false);
			$avatar->logChange(false);
			$avatar->silentRunning(true);
			$file = Picture::avatar($seed);
			if ($avatar->setImage($file))
			{
				$avatar->updateAvatar();
			}
			@unlink($file);
		}
		return true;
	}

	/** The category and forums, one for each subject. */
	public function addForums(): array
	{
		$ids = array_filter($this->ids('node'), fn($id) => (bool) $this->app->em()->find('XF:Forum', $id));
		if ($ids)
		{
			return array_values($ids);
		}
		$categories = array_filter($this->ids('node'), fn($id) => (bool) $this->app->em()->find('XF:Category', $id));
		$category = $categories ? (int) reset($categories) : $this->addNode('Category', 'Example forums', '', 0, 9000);
		// a node gets its place in the tree at the end of the request, and can't be a parent before that
		\XF::triggerRunOnce();
		$this->app->em()->clearEntityCache();
		$ids = [];
		foreach (Content::FORUMS AS $title => [$description])
		{
			$ids[] = $this->addNode('Forum', $title, $description, $category, 10 * (count($ids) + 1));
		}
		return $ids;
	}

	protected function addNode(string $type, string $title, string $description, int $parent, int $order): int
	{
		$node = $this->app->em()->create('XF:Node');
		$node->bulkSet([
			'node_type_id' => $type,
			'title' => $title,
			'description' => $description,
			'parent_node_id' => $parent,
			'display_order' => $order,
		]);
		$data = $node->getDataRelationOrDefault(false);
		$node->addCascadedSave($data);
		$node->save();
		$this->remember('node', $node->node_id);
		return $node->node_id;
	}

	public function addThread(int $number, int $replies, bool $pictures, bool $reactions): void
	{
		$forums = $this->addForums();
		$users = $this->app->em()->findByIds('XF:User', $this->ids('user'))->toArray();
		if (!$forums || !$users)
		{
			return;
		}
		$subjects = array_values(Content::FORUMS);
		$which = $number % count($subjects);
		$forumId = $forums[$which] ?? $forums[0];
		/** @var Forum|null $forum */
		$forum = $this->app->em()->find('XF:Forum', $forumId);
		if (!$forum)
		{
			return;
		}
		$threads = $subjects[$which][1];
		$round = intdiv($number, count($subjects));
		[$title, $message, $picture] = $threads[$round % count($threads)];
		if ($round >= count($threads))
		{
			$title .= ' (' . (intdiv($round, count($threads)) + 1) . ')';
		}

		// newer threads later in the list, all within the last two months
		$time = \XF::$time - random_int(3600, 60 * 86400);
		$author = $users[array_rand($users)];
		$thread = $this->at($time, fn() => \XF::asVisitor($author, function () use ($forum, $title, $message, $picture, $pictures, $number, $author)
		{
			/** @var \XF\Service\Thread\Creator $creator */
			$creator = $this->app->service('XF:Thread\Creator', $forum);
			$creator->setIsAutomated();
			$creator->setPerformValidations(false);
			$creator->logIp(false);
			$creator->setContent($title, $message, false);
			$creator->setDiscussionState('visible');
			if ($picture && $pictures)
			{
				$creator->setAttachmentHash($this->addPictures($author, 1 + $number % 3, $number));
			}
			return $creator->save();
		}));
		$this->remember('thread', $thread->thread_id);
		$thread->fastUpdate('view_count', random_int(20, 900));

		$ids = [$thread->first_post_id];
		$dates = [$thread->first_post_id => $time];
		$count = $replies ? random_int(0, $replies) : 0;
		$texts = Content::REPLIES;
		shuffle($texts);
		for ($i = 0; $i < $count; $i++)
		{
			$time += random_int(300, max(600, (int) ((\XF::$time - $time) / ($count - $i + 1))));
			if ($time >= \XF::$time)
			{
				break;
			}
			$user = $users[array_rand($users)];
			$ids[] = $this->at($time, fn() => \XF::asVisitor($user, function () use ($thread, $texts, $i)
			{
				/** @var \XF\Service\Thread\Replier $replier */
				$replier = $this->app->service('XF:Thread\Replier', $thread);
				$replier->setIsAutomated();
				$replier->setPerformValidations(false);
				$replier->logIp(false);
				$replier->setMessage($texts[$i % count($texts)], false);
				$post = $replier->getPost();
				$post->message_state = 'visible';
				return $replier->save()->post_id;
			}));
			$dates[end($ids)] = $time;
		}

		// XenForo always saves a new post with the current time
		foreach ($dates AS $id => $date)
		{
			$this->db->update('xf_post', ['post_date' => $date], 'post_id = ?', $id);
		}
		$this->app->em()->clearEntityCache();
		$thread = $this->app->em()->find('XF:Thread', $thread->thread_id);
		$thread->fastUpdate('post_date', $dates[$thread->first_post_id]);
		$thread->rebuildCounters();
		$thread->save();
		$this->db->query('UPDATE xf_news_feed AS feed INNER JOIN xf_post AS post ON (post.post_id = feed.content_id) SET feed.event_date = post.post_date WHERE feed.content_type = \'post\' AND post.thread_id = ?', $thread->thread_id);
		$this->db->query('UPDATE xf_news_feed SET event_date = ? WHERE content_type = \'thread\' AND content_id = ?', [$thread->post_date, $thread->thread_id]);

		if ($reactions)
		{
			$this->addReactions($ids, $users, $time);
		}
	}

	/** @return string attachment hash */
	protected function addPictures(User $user, int $count, int $seed): string
	{
		$hash = md5(\XF::generateRandomString(32));
		$handler = $this->app->repository('XF:Attachment')->getAttachmentHandler('post');
		for ($i = 0; $i < $count; $i++)
		{
			$path = Picture::landscape($seed * 10 + $i);
			$file = new FileWrapper($path, 'picture-' . ($i + 1) . '.jpg');
			/** @var \XF\Service\Attachment\Preparer $preparer */
			$preparer = $this->app->service('XF:Attachment\Preparer');
			$preparer->insertAttachment($handler, $file, $user, $hash);
			@unlink($path);
		}
		return $hash;
	}

	protected function addReactions(array $postIds, array $users, int $time): void
	{
		$active = $this->db->fetchAllColumn('SELECT reaction_id FROM xf_reaction WHERE active = 1 AND reaction_score > 0 ORDER BY display_order LIMIT 3') ?: [1];
		$repo = $this->app->repository('XF:Reaction');
		// a thread and post that were just made can't be changed again by a reaction in older versions of XenForo
		$this->app->em()->clearEntityCache();
		foreach ($postIds AS $index => $postId)
		{
			$post = $this->app->em()->find('XF:Post', $postId);
			if (!$post)
			{
				continue;
			}
			$fans = (array) array_rand($users, min(count($users), $index ? random_int(1, 3) : random_int(1, 7)));
			foreach ($index && random_int(0, 2) ? [] : $fans AS $key)
			{
				if ($users[$key]->user_id !== $post->user_id)
				{
					// not published: no alerts and nothing in the news feed
					$this->at($time, fn() => $repo->insertReaction($active[random_int(0, count($active) - 1)], 'post', $postId, $users[$key], false));
					$this->db->update('xf_reaction_content', ['reaction_date' => $time], 'content_type = ? AND content_id = ? AND reaction_user_id = ?', ['post', $postId, $users[$key]->user_id]);
				}
			}
		}
	}

	/** Totals that are only right when everything is there. */
	public function finish(): void
	{
		foreach ($this->ids('node') AS $id)
		{
			$forum = $this->app->em()->find('XF:Forum', $id);
			if ($forum)
			{
				$forum->rebuildCounters();
				$forum->save(false);
			}
		}
	}

	// ------------------------------------------------------------ removing

	/** Removes one item. @return bool false when only items are left that have to stay */
	public function removeNext(array &$kept): bool
	{
		foreach (['thread', 'user', 'node'] AS $type)
		{
			foreach (array_reverse($this->ids($type)) AS $id)
			{
				if (isset($kept["$type-$id"]))
				{
					continue;
				}
				$this->remove($type, (int) $id, $kept);
				return true;
			}
		}
		return false;
	}

	protected function remove(string $type, int $id, array &$kept): void
	{
		$names = ['thread' => 'XF:Thread', 'user' => 'XF:User', 'node' => 'XF:Node'];
		$entity = $this->app->em()->find($names[$type], $id);
		if (!$entity)
		{
			$this->forget($type, $id);
			return;
		}

		if ($type === 'thread')
		{
			// somebody real replied: the thread isn't only an example any more
			$real = $this->db->fetchOne('SELECT 1 FROM xf_post AS post LEFT JOIN xf_ffdk_demo AS demo ON (demo.content_type = \'user\' AND demo.content_id = post.user_id)
				WHERE post.thread_id = ? AND demo.content_id IS NULL LIMIT 1', $id);
			if ($real)
			{
				$kept["thread-$id"] = true;
				return;
			}
		}
		else if ($type === 'user')
		{
			// members keep their posts in threads that stay
			if ($entity->is_admin || $entity->is_moderator || $this->db->fetchOne('SELECT 1 FROM xf_post WHERE user_id = ? LIMIT 1', $id))
			{
				$kept["user-$id"] = true;
				return;
			}
		}
		else if ($this->db->fetchOne('SELECT 1 FROM xf_thread WHERE node_id = ? LIMIT 1', $id) || $this->db->fetchOne('SELECT 1 FROM xf_node WHERE parent_node_id = ? LIMIT 1', $id))
		{
			$kept["node-$id"] = true;
			return;
		}

		$entity->delete();
		$this->forget($type, $id);
	}
}
