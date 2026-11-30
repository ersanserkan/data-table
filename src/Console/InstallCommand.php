<?php

namespace ErsanSerkan\DataTable\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

class InstallCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'data-table:install
        {--css=resources/css/app.css : The Tailwind stylesheet of the app, from the app\'s folder}
        {--migrate : Run the migrations without asking}';

    /**
     * @var string
     */
    protected $description = 'Set the data table up: its migrations and the line in the app\'s stylesheet';

    public function handle(): int
    {
        $this->call('vendor:publish', ['--tag' => 'data-table-migrations']);

        if ($this->option('migrate') || $this->confirm('Run the migrations now?', true)) {
            $this->call('migrate');
        }

        $this->importStylesheet();
        $this->checkForToast();
        $this->pointOutOldImport();

        $this->components->info('Rebuild your assets, for example with [npm run build].');

        return self::SUCCESS;
    }

    /**
     * Add the package's stylesheet to the app's, right after Tailwind. Tailwind only sees the
     * classes of the package's views through that line.
     */
    protected function importStylesheet(): void
    {
        $stylesheet = base_path((string) $this->option('css'));
        $target = dirname(__DIR__, 2).'/resources/css/data-table.css';
        $line = "@import '".$this->relativePath(dirname($stylesheet), $this->pathInVendor($target))."';";

        if (! File::exists($stylesheet)) {
            $this->components->warn("[{$this->option('css')}] was not found. Add this line to your Tailwind stylesheet, after the import of Tailwind:");
            $this->line('  '.$line);

            return;
        }

        $contents = File::get($stylesheet);

        if (Str::contains($contents, 'data-table/resources/css/data-table.css')) {
            $this->components->info("[{$this->option('css')}] already imports the data table's stylesheet.");

            return;
        }

        $withImport = preg_replace('/^[ \t]*@import\s+[\'"]tailwindcss[\'"][^;]*;[ \t]*$/m', "$0\n".$line, $contents, 1, $count);

        if ($count !== 1 || $withImport === null) {
            $this->components->warn("No import of Tailwind was found in [{$this->option('css')}]. Add this line after it yourself:");
            $this->line('  '.$line);

            return;
        }

        File::put($stylesheet, $withImport);

        $this->components->info("Added the data table's stylesheet to [{$this->option('css')}].");
    }

    /**
     * Messages from actions are Flux toasts, which need their component in the layout.
     */
    protected function checkForToast(): void
    {
        if (! File::isDirectory(resource_path('views'))) {
            return;
        }

        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $view) {
            if (Str::contains($view->getContents(), '<flux:toast')) {
                return;
            }
        }

        $this->components->warn('None of your views has [<flux:toast />]. Add it to your layout: the table shows its messages as Flux toasts.');
    }

    /**
     * The table loads its script itself now, so an import left from an older install is no longer needed.
     */
    protected function pointOutOldImport(): void
    {
        foreach (['resources/js/app.js', 'resources/js/app.ts'] as $entry) {
            if (File::exists(base_path($entry)) && Str::contains(File::get(base_path($entry)), 'data-table/resources/js/data-table.js')) {
                $this->components->info("[{$entry}] still imports the data table's script. The table loads it itself now, so you can remove that line.");
            }
        }
    }

    /**
     * Get the package file as the app reaches it through its vendor folder, when it does. A package
     * installed from a local path is a link there, and the link is the path to import from.
     */
    protected function pathInVendor(string $path): string
    {
        $inVendor = base_path('vendor/ersanserkan/data-table/resources/css/data-table.css');

        return File::exists($inVendor) ? $inVendor : $path;
    }

    /**
     * Get the path of a file as seen from a folder, e.g. "../../vendor/…".
     */
    protected function relativePath(string $from, string $to): string
    {
        $from = explode('/', trim(str_replace('\\', '/', $from), '/'));
        $to = explode('/', trim(str_replace('\\', '/', $to), '/'));

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return str_repeat('../', count($from)).implode('/', $to);
    }
}
