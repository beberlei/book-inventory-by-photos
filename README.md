# Book Inventory 

Provides tools for an extremely low-effort book inventory mechanism:

1. You take photos of all books that you or your organization owns.
2. You create a Google Photos album and share it with the person setting up this script with a Google API token.
3. You configure this repository and put in a Google API Key and OpenAI Key.
4. Run a script with the input the Google Photos Album URL. Script pushes each photo to OpenAI individually, to find out the title, author(s) and ISBN, a classification of the book, age-range. Script should run in long running way, detect both Google and OpenAI rate limits and implement waiting.
5. Export the books as CSV

Specifications:

* PHP 8.4+
* Composer package symfony/ai for communication with OpenAI
* Composer package google/apiclient to fetch Photos

Code samples:

use Symfony\AI\Platform\Message\Content\Image;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

$messages = new MessageBag(
    Message::forSystem('You are a book image analyzer bot that helps identify books shown in photos.'),
    Message::ofUser(
        'Extract book title, author and ISBN from this image. If multiple books are detected use the one being shown the most. Return metadata as JSON with format {"title": "..", "authors": "...", "isbn": "...", "classification": "...", "age-range": "..."}',
        new ImageUrl('https://foo.com/bar.png'), // URL to an image
    ),
);
$result = $agent->call($messages);
