<?php
// 单链表函数题种子：课堂练习分类、学生模板、评测驱动与 5 组测试用例
// 用法：php bin/linklist_seed.php

use think\facade\Db;

$root = __DIR__ . '/..';
require $root . '/vendor/autoload.php';
$app = new \think\App($root);
$app->initialize();

$driverCode = <<<'CPP'
#include <iostream>
#include <string>
using namespace std;

int main()
{
    ios::sync_with_stdio(false);
    cin.tie(nullptr);

    LinkList L = NULL;
    Status initStatus = InitList_L(L);
    cout << "INIT " << initStatus << '\n';

    string op;
    while (cin >> op) {
        if (op == "I") {
            int i;
            ElemType e;
            cin >> i >> e;
            cout << "I " << ListInsert_L(L, i, e) << '\n';
        } else if (op == "D") {
            int i;
            ElemType e = 0;
            cin >> i;
            Status status = ListDelete_L(L, i, e);
            cout << "D " << status;
            if (status == OK) cout << ' ' << e;
            cout << '\n';
        } else if (op == "G") {
            int i;
            ElemType e = 0;
            cin >> i;
            Status status = GetElem_L(L, i, e);
            cout << "G " << status;
            if (status == OK) cout << ' ' << e;
            cout << '\n';
        } else if (op == "L") {
            ElemType e;
            cin >> e;
            cout << "L " << LocateElem_L(L, e) << '\n';
        } else if (op == "H") {
            int n;
            cin >> n;
            cout << "H " << CreateList_H(L, n) << '\n';
        } else if (op == "R") {
            int n;
            cin >> n;
            cout << "R " << CreateList_R(L, n) << '\n';
        } else if (op == "P") {
            PrintList_L(L);
        } else {
            return 2;
        }
    }
    return 0;
}
CPP;

$codeTemplate = <<<'CPP'
#include <iostream>                 // 引入输入输出流，cout、cin、endl 来自此处
#include <cstdlib>                  // 引入 exit()，用于内存分配失败时退出
using namespace std;                // 使用标准命名空间，省略 std:: 前缀

#define OK 1                        // 操作成功状态码
#define ERROR 0                     // 操作失败状态码
#define OVERFLOW -1                 // 内存分配失败状态码
typedef int Status;                 // 函数返回值类型，取值为上述三个状态码
typedef int ElemType;               // 表中元素类型，本实验定义为 int

// 固定结点结构（学生不得修改函数名、参数顺序与引用方式）
typedef struct LNode {
    ElemType data;                  // 数据域：存放结点元素
    struct LNode *next;            // 指针域：指向后继结点
} LNode, *LinkList;               // LNode 为结点类型，LinkList 为链表头指针类型

// 1. 初始化：构造一个带头结点的空链表
Status InitList_L(LinkList &L)
{
    // TODO：学生在此填写
    // （1）申请一个头结点，地址存入 L（LinkList 为指针引用）
    // （2）若申请失败（L 为空指针），exit(OVERFLOW)
    // （3）L->next 置 NULL，表示空链表，返回 OK

}

// 2. 取值：取链表第 i 个结点的元素，存入引用参数 e
Status GetElem_L(LinkList L, int i, ElemType &e)
{
    // TODO：学生在此填写
    // （1）p 指向首元结点 L->next，计数器 j 置 1
    // （2）顺链向后移动：p 不为空且 j<i 时，p=p->next，j++
    // （3）若 i<1 或 p 为空指针，说明位置非法，返回 ERROR
    // （4）e=p->data，取出第 i 个结点元素，返回 OK

}

// 3. 查找：按值查找 e，返回所在位序；找不到返回 0
int LocateElem_L(LinkList L, ElemType e)
{
    // TODO：学生在此填写
    // （1）p 指向首元结点，位序 j 置 1
    // （2）遍历链表，data 与 e 相等时返回位序 j
    // （3）遍历结束仍未找到，返回 0

}

// 4. 插入：在链表第 i 位插入元素 e
Status ListInsert_L(LinkList &L, int i, ElemType e)
{
    // TODO：学生在此填写
    // （1）找到第 i-1 个结点 p（前驱）；i=1 时前驱为头结点 L
    // （2）若前驱不存在或位置非法，返回 ERROR
    // （3）申请新结点 s，存入数据 e
    // （4）s->next=p->next; p->next=s; 完成插入，返回 OK

}

// 5. 删除：删除链表第 i 位元素，被删元素通过引用 e 带回
Status ListDelete_L(LinkList &L, int i, ElemType &e)
{
    // TODO：学生在此填写
    // （1）找到第 i-1 个结点 p（前驱）
    // （2）若 p 为空或 p->next 为空，位置非法，返回 ERROR
    // （3）q=p->next 指向待删结点；e=q->data 带回元素
    // （4）p->next=q->next; delete q; 释放结点，返回 OK

}

// 6. 前插法（头插法）：依次读入 n 个元素，逐个插到头结点之后
Status CreateList_H(LinkList &L, int n)
{
    // TODO：学生在此填写
    // （1）先构造空链表：L->next=NULL
    // （2）循环 n 次：cin 读入元素 x，申请新结点 s 并存入 x
    // （3）s->next=L->next; L->next=s; 新结点插到头结点之后
    // （4）全部建立完成后返回 OK

}

// 7. 后插法（尾插法）：依次读入 n 个元素，逐个接到链表尾部
Status CreateList_R(LinkList &L, int n)
{
    // TODO：学生在此填写
    // （1）先构造空链表：L->next=NULL，用尾指针 r 指向头结点 L
    // （2）循环 n 次：cin 读入元素 x，申请新结点 s 并存入 x，s->next=NULL
    // （3）r->next=s; r=s; 接到尾部后尾指针后移
    // （4）全部建立完成后返回 OK

}

// 辅助：遍历打印链表中所有元素，空格分隔，末尾换行
void PrintList_L(LinkList L)
{
    // TODO：学生在此填写
    // （1）p 从首元结点开始顺链遍历
    // （2）输出 data 与空格
    // （3）遍历结束输出 endl 换行

}

// 本地调试主函数（提交实验系统前必须删除）
int main()
{
    LinkList L;
    ElemType e;

    InitList_L(L);

    ListInsert_L(L, 1, 10);
    ListInsert_L(L, 2, 20);
    ListInsert_L(L, 2, 15);
    PrintList_L(L);                        // 预期输出：10 15 20

    GetElem_L(L, 2, e);
    cout << "第2个元素：" << e << endl;     // 预期输出：第2个元素：15

    cout << "查找20的位序：" << LocateElem_L(L, 20) << endl;  // 预期输出：3

    ListDelete_L(L, 2, e);
    PrintList_L(L);                        // 预期输出：10 20

    // 也可改用创建方法建表，例如：
    // CreateList_H(L, 3);   // 头插法，依次输入 10 20 15
    // CreateList_R(L, 3);   // 尾插法，依次输入 10 20 15
    return 0;
}
CPP;

$description = <<<'HTML'
<p>本题使用<strong>带头结点的单链表</strong>，结点数据类型为 <code>int</code>。请按模板补全初始化、取值、查找、插入、删除、头插建表、尾插建表和打印函数。</p>
<ol>
    <li><code>GetElem_L</code>：位序从 1 开始，合法时通过引用参数 <code>e</code> 返回元素。</li>
    <li><code>LocateElem_L</code>：返回第一个等于 <code>e</code> 的元素位序，找不到返回 0。</li>
    <li><code>ListInsert_L</code> / <code>ListDelete_L</code>：成功返回 1，位置非法返回 0。</li>
    <li><code>CreateList_H</code>：头插法建表，最终元素顺序与输入顺序相反。</li>
    <li><code>CreateList_R</code>：尾插法建表，最终元素顺序与输入顺序一致。</li>
</ol>
<p><strong>模板中的 main 仅供本地调试，提交实验系统前必须删除。</strong>在线评测会自动拼接评测驱动。</p>
HTML;

$inputDesc = '<p>一般操作无需自行读取输入；<code>CreateList_H</code> 和 <code>CreateList_R</code> 按模板使用 <code>cin</code> 读入 <code>n</code> 个元素。</p>';
$outputDesc = '<p><code>PrintList_L</code> 按当前链表顺序输出有效元素，空格分隔并换行。其他函数的返回值和被删、取值结果由评测驱动检查。</p>';
$hint = '<p>插入和删除应先找到第 <code>i-1</code> 个结点；删除第 1 个元素时，前驱是头结点。注意判断 <code>p</code> 和 <code>p-&gt;next</code> 是否为空。</p>';

$sampleInput = <<<'TXT'
I 1 10
I 2 20
I 2 15
P
G 2
L 20
D 2
P
L 15
TXT;
$sampleOutput = <<<'TXT'
INIT 1
I 1
I 1
I 1
10 15 20
G 1 15
L 3
D 1 15
10 20
L 0
TXT;

$categoryId = intval(Db::name('oj_categories')->where('name', '课堂练习')->value('id'));
if (!$categoryId) {
    $categoryId = intval(Db::name('oj_categories')->insertGetId([
        'name' => '课堂练习',
        'parent_id' => 0,
        'sort' => 0,
        'create_time' => date('Y-m-d H:i:s'),
    ]));
}

$data = [
    'category_id' => $categoryId,
    'title' => '单链表的基本操作',
    'description' => $description,
    'input_desc' => $inputDesc,
    'output_desc' => $outputDesc,
    'hint' => $hint,
    'sample_input' => $sampleInput,
    'sample_output' => $sampleOutput,
    'languages' => 'cpp',
    'difficulty' => 1,
    'time_limit' => 1000,
    'memory_limit' => 65536,
    'total_score' => 100,
    'score_mode' => 'case',
    'ignore_trailing' => 1,
    'random_cases' => 0,
    'tags' => '数据结构,单链表,函数实现',
    'driver_code' => $driverCode,
    'code_template' => $codeTemplate,
    'is_public' => 1,
    'sort' => 110,
    'update_time' => date('Y-m-d H:i:s'),
];

$problem = Db::name('oj_problems')->where('title', '单链表的基本操作')->find();
if ($problem) {
    $problemId = intval($problem['id']);
    Db::name('oj_problems')->where('id', $problemId)->update($data);
} else {
    $problemId = intval(Db::name('oj_problems')->insertGetId(array_merge($data, [
        'create_time' => date('Y-m-d H:i:s'),
    ])));
}

$cases = [
    [
        'name' => '公开样例：插入、取值、查找、删除与打印',
        'type' => 1,
        'sort' => 1,
        'score' => 20,
        'input' => $sampleInput,
        'output' => $sampleOutput,
    ],
    [
        'name' => '尾插法建表及首尾操作',
        'type' => 2,
        'sort' => 2,
        'score' => 20,
        'input' => <<<'TXT'
R 5
10 20 30 40 50
P
G 1
G 5
L 40
L 99
I 6 60
P
D 1
D 5
P
TXT,
        'output' => <<<'TXT'
INIT 1
R 1
10 20 30 40 50
G 1 10
G 1 50
L 4
L 0
I 1
10 20 30 40 50 60
D 1 10
D 1 60
20 30 40 50
TXT,
    ],
    [
        'name' => '头插法建表及首尾插删',
        'type' => 2,
        'sort' => 3,
        'score' => 20,
        'input' => <<<'TXT'
H 5
10 20 30 40 50
P
G 1
G 5
L 10
I 1 5
I 7 60
P
D 1
D 6
P
TXT,
        'output' => <<<'TXT'
INIT 1
H 1
50 40 30 20 10
G 1 50
G 1 10
L 5
I 1
I 1
5 50 40 30 20 10 60
D 1 5
D 1 60
50 40 30 20 10
TXT,
    ],
    [
        'name' => '空表、非法位置及顺序边界',
        'type' => 2,
        'sort' => 4,
        'score' => 20,
        'input' => <<<'TXT'
G 1
D 1
L 10
I 0 5
I 2 20
I 1 10
P
I 3 30
I 2 20
P
G 0
G 4
D 0
D 4
D 2
P
D 1
P
D 1
P
L 99
TXT,
        'output' => <<<'TXT'
INIT 1
G 0
D 0
L 0
I 0
I 0
I 1
10
I 0
I 1
10 20
G 0
G 0
D 0
D 0
D 1 20
10
D 1 10

D 0

L 0
TXT,
    ],
    [
        'name' => '重复元素、混合操作及两种建表切换',
        'type' => 2,
        'sort' => 5,
        'score' => 20,
        'input' => <<<'TXT'
R 6
7 3 9 3 7 11
P
L 3
L 11
D 4
I 4 15
P
G 4
D 1
D 5
P
H 4
1 2 3 4
P
R 3
8 9 10
P
TXT,
        'output' => <<<'TXT'
INIT 1
R 1
7 3 9 3 7 11
L 2
L 6
D 1 3
I 1
7 3 9 15 7 11
G 1 15
D 1 7
D 1 11
3 9 15 7
H 1
4 3 2 1
R 1
8 9 10
TXT,
    ],
];

Db::transaction(function () use ($problemId, $cases) {
    Db::name('oj_test_cases')->where('problem_id', $problemId)->delete();
    foreach ($cases as $case) {
        Db::name('oj_test_cases')->insert(array_merge($case, [
            'problem_id' => $problemId,
            'enabled' => 1,
            'create_time' => date('Y-m-d H:i:s'),
        ]));
    }
});

echo "单链表题目已就绪，ID={$problemId}，测试用例=" . count($cases) . "\n";
