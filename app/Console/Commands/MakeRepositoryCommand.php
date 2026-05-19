<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MakeRepositoryCommand extends Command
{
    // command နာမည် သတ်မှတ်ခြင်း
    protected $signature = 'make:repository {name}';
    protected $description = 'Create a new repository class';

    public function handle()
    {
        $name = $this->argument('name');
        $directory = app_path('Repositories');
        $path = $directory . '/' . $name . '.php';

        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if (File::exists($path)) {
            $this->error("Repository {$name} already exists!");
            return;
        }

        $template = "<?php\n\nnamespace App\Repositories;\n\nclass {$name}\n{\n    // Logic here\n}\n";

        File::put($path, $template);
        $this->info("Repository {$name} created successfully at app/Repositories/{$name}.php");
    }
}