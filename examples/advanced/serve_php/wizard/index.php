<?php

// The first step asks for a name, the second one for a color, and sends both to
// the URL the task waits on

$name = $_POST['name'] ?? null;
$doneUrl = getenv('WIZARD_DONE_URL') ?: exit('Start this wizard with its Castor task.');

?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Project setup</title>
<link rel="stylesheet" href="/style.css">

<?php if (null === $name) { ?>
    <form method="post">
        <label>Step 1 of 2 <progress value="1" max="2"></progress></label>
        <h1><label for="name">Name your project</label></h1>
        <p><input id="name" name="name" value="<?php echo htmlspecialchars($_GET['name'] ?? ''); ?>" required autofocus></p>
        <p><button>Next</button></p>
    </form>
<?php } else { ?>
    <form method="post" action="<?php echo htmlspecialchars($doneUrl); ?>">
        <label>Step 2 of 2 <progress value="2" max="2"></progress></label>
        <input type="hidden" name="name" value="<?php echo htmlspecialchars($name); ?>">
        <h1><label for="color">Pick a color for <?php echo htmlspecialchars($name); ?></label></h1>
        <p><input type="color" id="color" name="color" value="#2f6fdb" oninput="document.documentElement.style.setProperty('--accent', this.value)"></p>
        <p><button>Save</button> or <a href="/?name=<?php echo urlencode($name); ?>">go back</a></p>
    </form>
<?php } ?>
