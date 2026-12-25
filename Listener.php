<?php

namespace ForumForge\DevKit;

use XF\App;
use XF\Http\Response;

class Listener
{
	public static function appSetup(App $app)
	{
		if ($app instanceof \XF\Pub\App)
		{
			Recorder::prepare($app);
		}
	}

	public static function appPubStartEnd(App $app)
	{
		Recorder::start($app);
	}

	public static function appPubComplete(App $app, Response &$response)
	{
		if (Recorder::$running)
		{
			Recorder::finish($app, $response);
		}
		else if (\XF::visitor()->is_admin)
		{
			Toolbar::insert($app, $response, null);
		}
	}
}
