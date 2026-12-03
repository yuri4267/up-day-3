<?php
date_default_timezone_set('Asia/Yekaterinburg');

class Task
{
    public $id;
    public $title;
    public $done = false;   // по умолчанию задача не выполнена
    public string $priority;
    public string $date;

    public function __construct($id, $title, $priority)
    {
        $this->id = $id;
        $this->title = $title;
        $this->priority = in_array($priority, ['regular', 'important']) ? $priority : 'regular';
        $this->date = date('d.m.Y H:i');
    }

    // переключить статус "выполнено / не выполнено"
    public function toggle()
    {
        $this->done = !$this->done;
    }

    // превратить объект в массив (понадобится для сохранения в файл)
    public function toArray()
    {
        return [
                "id" => $this->id,
                "title" => $this->title,
                "done" => $this->done,
                "priority" => $this->priority,
                "date" => $this->date
        ];
    }

    // восстановить объект из массива (статический метод-фабрика)
    public static function fromArray($a)
    {
        $task = new Task($a["id"], $a["title"], $a["priority"]);
        $task->done = $a["done"];
        $task->date = $a["date"];
        return $task;
    }
}

class TaskList
{
    private $tasks = [];              // массив объектов Task
    private $file = "tasks.json";     // файл-хранилище

    public function add(Task $t)
    {
        $this->tasks[] = $t;
    }

    public function all()
    {
        return $this->tasks;
    }

    public function sorted(): array
    {
        $arr = $this->tasks;
        usort($arr, function ($a, $b) {
            if ($a->done && !$b->done) {
                return 1;
            } elseif ($b->done && !$a->done) {
                return -1;
            }
            if ($a->priority == "regular" && $b->priority == "important") {
                return 1;
            } elseif ($b->priority == "regular" && $a->priority == "important") {
                return -1;
            } else {
                return 0;
            }
        });
        return $arr;
    }

    // id для новой задачи: максимальный существующий + 1
    public function nextId()
    {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id)
    {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id)
    {
        $this->tasks = array_values(array_filter(
                $this->tasks,
                fn($t) => $t->id !== $id
        ));
    }

    public function save()
    {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
                $this->file,
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load()
    {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }

    public function countDone(): int
    {
        $count = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) {
                $count++;
            }
        }
        return $count;
    }

    public function filter($mode): array
    {
        $result = [];
        $sorted = $this->sorted();
        if ($mode === 'done') {
            foreach ($sorted as $t) {
                if ($t->done) {
                    $result[] = $t;
                }
            }
        } elseif ($mode === 'active') {
            foreach ($sorted as $t) {
                if (!$t->done) {
                    $result[] = $t;
                }
            }
        } else {
            return $sorted;
        }
        return $result;
    }
}

$list = new TaskList();
$list->load();

// 1. Добавление задачи (форма отправлена методом POST)
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $list->add(new Task($list->nextId(), trim($_POST["title"]), trim($_POST["priority"])));
    $list->save();
    header("Location: index.php");   // перезагрузка, чтобы форма не отправилась повторно
    exit;
}

// 2. Переключение статуса (ссылка ?toggle=ID)
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php");
    exit;
}

// 3. Удаление (ссылка ?delete=ID)
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: index.php");
    exit;
}


?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body {
            font-family: sans-serif;
            max-width: 600px;
            margin: 30px auto;
        }

        .done {
            text-decoration: line-through;
            color: gray;
        }

        li {
            margin: 6px 0;
        }

        a {
            color: #047857;
            text-decoration: none;
            margin-left: 8px;
        }
    </style>
</head>
<body>
<h1>Мой список задач</h1>
<p>Всего задач: <?= count($list->all()) ?>, выполнено: <?= $list->countDone() ?>,
    осталось <?= count($list->all()) - $list->countDone() ?></p>
<form method="post">
    <input type="text" name="title" placeholder="Новая задача..." required>
    <br> <br>
    <label>Приоритет:
        <select name="priority">
            <option value="regular">Обычный</option>
            <option value="important">Важный</option>
        </select>
    </label> <br> <br>
    <button type="submit">Добавить</button>
</form>
<h2 style="margin-top: 32px;">Фильтр</h2>
<form>
    <select name="filter">
        <option value="all">Все</option>
        <option value="active">Активные</option>
        <option value="done">Выполненные</option>
    </select>
    <button type="submit">Применить</button>
</form>

<ul>
    <?php if (isset($_GET["filter"])): ?>
        <?php foreach ($list->filter($_GET["filter"]) as $t): ?>
            <li class="<?= $t->done ? "done" : "" ?>">
                <?= $t->priority === "important" ? "🔥" : "" ?>  <?= htmlspecialchars($t->title) ?>
                <a href="?toggle=<?= $t->id ?>">✓</a>
                <a href="?delete=<?= $t->id ?>">✖</a>
                <br>
                <p style="opacity: 52%"><?= $t->date ?></p>
            </li>
        <?php endforeach; ?>
    <?php else: ?>
        <?php foreach ($list->sorted() as $t): ?>
            <li class="<?= $t->done ? "done" : "" ?>">
                <?= $t->priority === "important" ? "🔥" : "" ?>  <?= htmlspecialchars($t->title) ?>
                <a href="?toggle=<?= $t->id ?>">✓</a>
                <a href="?delete=<?= $t->id ?>">✖</a>
                <br>
                <p style="opacity: 52%"><?= $t->date ?></p>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<?php if (count($list->all()) === 0): ?>
    <p>Пока задач нет. Добавьте первую!</p>
<?php endif; ?></body>
</html>