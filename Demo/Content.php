<?php

namespace ForumForge\DevKit\Demo;

/**
 * Example names, forums, threads and replies. In English only, because it is example content.
 */
class Content
{
	const NAMES = [
		'Amelia Hart', 'Ben_Walker', 'CoastalClara', 'DaveInTheShed', 'Elena Rossi', 'FernAndMoss', 'GeorgeP', 'HillTopHannah', 'Ivan Petrov', 'JuneBug',
		'Karl M', 'LenaOnWheels', 'MarcoV', 'NightOwlNina', 'Oliver Stone-Reed', 'PaperKite', 'QuietQuinn', 'RosaMay', 'SamTheBaker', 'Tomasz K',
		'UmaPatel', 'VintageVic', 'WillowLane', 'Xavier Dupont', 'Yuki T', 'ZoeB', 'AlderAndAsh', 'BrightonBill', 'CopperKettle', 'DotAndDash',
		'EarlyBirdEmma', 'FinnSails', 'GraceHopkins', 'HarborLights', 'IrisBloom', 'JackOfTrades', 'KettleOn', 'LucasF', 'MapleMike', 'NoorA',
		'OldPostOffice', 'PepperPot', 'RiverBend', 'SunnySideSue', 'TrailMixTess', 'UrbanFox', 'Valentina G', 'WoodworkWes', 'YellowDoor', 'ZigZagZach',
	];

	const LOCATIONS = ['Lisbon', 'Bristol', 'Ghent', 'Vancouver', 'Galway', 'Leipzig', 'Turin', 'Aarhus', 'Porto', 'Utrecht', '', ''];

	/** forum title => [description, threads as [title, first post, picture allowed]] */
	const FORUMS = [
		'Photography' => ['Share your pictures and talk about cameras, lenses and light.', [
			['First morning with my new camera', "I was up before sunrise to try it out. The colours surprised me, even without any editing.\n\nWhat would you have done differently?", true],
			['Which lens do you use most?', "I have three lenses and one of them never leaves the camera. For me it is the 35 mm.\n\nWhich one is it for you, and why?", false],
			['A walk along the coast', "The weather changed every ten minutes, which made it a great day for pictures. These are my favourites.", true],
			['How do you organise your pictures?', "I have about 14,000 pictures in folders by date and I can never find anything.\n\n[LIST]\n[*]Do you use tags or folders?\n[*]Do you delete the ones you don't like?\n[*]Where do you keep a second copy?\n[/LIST]", false],
			['Fog in the valley', "I waited an hour for this and then it was gone in five minutes. Worth it!", true],
			['Tips for pictures in low light', "My evening pictures are always blurred. I don't want to carry a tripod everywhere. What settings do you start with?", false],
			['Monthly challenge: reflections', "The subject this month is [B]reflections[/B]. Post one picture and tell us how you made it.\n\nThe winner chooses the next subject.", true],
			['Is it worth repairing an old camera?', "I found my grandfather's camera in the attic. The shutter sticks, but otherwise it looks fine. The repair would cost more than a used one.", false],
			['Sunset from the hill behind our house', "No filter, I promise.", true],
			['Printing at home or at a shop?', "I want to put a few pictures on the wall. Has anyone compared the prices and the quality?", false],
		]],
		'Travel' => ['Trip reports, plans and questions about places.', [
			['Ten days by train: our route', "We went without flying this time. Nine trains, four cities and only one delay.\n\nI am happy to share the plan if you want to do something similar.", true],
			['What do you always pack and never use?', "For me it is the umbrella. I have carried it through six countries and it has never been open.", false],
			['Quiet places for a long weekend', "We are looking for somewhere without crowds in spring. Hills or sea, both are fine.\n\nThree hours by car at most.", false],
			['Three days in the mountains', "The huts were nearly empty and the paths were dry. This was the view on the second day.", true],
			['Travelling with a small dog', "Has anyone taken a dog on a night train? I have read the rules, but I would like to hear how it really went.", false],
			['Best breakfast you had on a trip', "Mine was bread, tomatoes and olive oil at a petrol station. I still think about it.", false],
			['Our little cabin by the lake', "No signal, no television and a boat. We didn't want to go home.", true],
			['How early do you book?', "I used to book everything months before. Now I only book the first night. How do you do it?", false],
		]],
		'Home and garden' => ['Projects around the house, plants and repairs.', [
			['My tomatoes are turning yellow', "Only the lower leaves, and only on two of the six plants. I water every evening.\n\nIs this too much water or too little?", false],
			['Before and after: the back garden', "It took most of the summer, but we finally have somewhere to sit.", true],
			['A shelf for the narrow space next to the fridge', "It is only 17 cm wide. I am thinking about something on wheels. Has anyone built one?", false],
			['Which plants survive a dark hallway?', "There is one small window to the north. I have already lost two ferns.", false],
			['Drill recommendations for a beginner', "I need it for shelves and curtain rails, nothing heavy. Is a cordless one enough?", false],
			['First harvest of the year', "Not much, but we grew it ourselves!", true],
			['How do you store your tools?', "Mine are in three boxes and the one I need is always in the third.", false],
		]],
		'Food and drink' => ['Recipes, questions and what went wrong.', [
			['My bread is always flat', "I follow the recipe exactly, but it spreads out instead of up.\n\n[QUOTE]Leave to rise for one hour in a warm place.[/QUOTE]\n\nMy kitchen is about 18 degrees. Could that be it?", false],
			['One-pot dinners for busy evenings', "We need new ideas. What is your quickest dinner that isn't pasta?", false],
			['Soup of the week', "Pumpkin, ginger and a little coconut milk. Ready in 30 minutes.", false],
			['Do you weigh or measure?', "I bought kitchen scales last month and I am never going back to cups.", false],
			['Coffee without a machine', "I use a simple filter and I am very happy with it. What do you use?", false],
			['What to do with too many apples?', "Our neighbour brought two full crates. We have made cake, sauce and juice so far.", false],
		]],
	];

	const REPLIES = [
		'Thanks for sharing this. I had the same question last week.', 'That looks great! How long did it take you?', 'I would start small and see how it goes. You can always change it later.',
		'I tried this once and it worked well for me. The second time was even better.', "Good question. I don't think there is one right answer, but I would go with the simple option.",
		'We did something similar last year. If you like, I can look up the details.', 'I agree with the post above. It makes a big difference.',
		"I'm not sure about that. It depends on how much time you want to spend on it.", 'Lovely! Please keep us posted.', 'This made my day. Thank you!',
		"Have you looked at a used one? I bought mine from a neighbour and it's still going strong.", 'I had no idea this was possible. I will try it at the weekend.',
		'My advice: take your time and write down what you did. It helps when something goes wrong.', "It happened to me too. In my case it was the simplest thing, and I had looked everywhere else first.",
		"Welcome to the club! Once you start, you can't stop.", 'Could you add a little more detail? Then it is easier to help.', "I've saved this thread for later.",
		"[B]Short answer:[/B] yes.\n\n[B]Long answer:[/B] yes, but do it on a dry day.", "Here is what works for me:\n\n[LIST=1]\n[*]Prepare everything the evening before.\n[*]Start early.\n[*]Stop when it isn't fun any more.\n[/LIST]",
		"I'd be careful with that. It worked for a while, and then I had to start again.", "That's a really nice idea. My sister would love it.", 'It took me three attempts, so don\'t give up.',
		'Has anyone else tried this since? I would love to hear how it went.', "I've done it both ways and I can't tell the difference.", 'Thanks, that solved it!',
		'What a view! Where was this?', 'I would do it again without thinking twice.', "I never thought of that. It's so obvious now that you say it.",
	];
}
