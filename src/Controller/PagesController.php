<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\Utility\Inflector;

/**
 * Static pages (home, help, about, terms...) rendered from templates/Pages.
 */
class PagesController extends AppController
{
    /**
     * Render a page: display('about', 'index') renders templates/Pages/about/index.php.
     *
     * @param string ...$path Path segments
     * @return \Cake\Http\Response|null
     */
    public function display(string ...$path)
    {
        if (!$path) {
            return $this->redirect('/');
        }
        foreach ($path as $segment) {
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $segment)) {
                throw new NotFoundException();
            }
        }
        $page = $path[0];
        $subpage = $path[1] ?? null;
        $title = Inflector::humanize((string)end($path));
        $this->set(compact('page', 'subpage'));
        $this->set('title', $title);

        return $this->render(implode('/', $path));
    }
}
