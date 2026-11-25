<?php 

namespace HighSolutions\TranslationManager\Console;

use HighSolutions\TranslationManager\Manager;
use Illuminate\Console\Command;

class CleanCommand extends Command 
{

    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'translation-tool:clean';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean empty translations';

    /** @var \HighSolutions\TranslationManager\Manager  */
    protected $manager;

    public function __construct(Manager $manager)
    {
        $this->manager = $manager;
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        $this->manager->cleanTranslations();
        $this->info("Done cleaning translations");
    }

}
