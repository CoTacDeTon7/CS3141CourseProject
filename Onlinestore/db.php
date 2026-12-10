<?php
function connectDB()
{
$config = parse_ini_file("/local/my_web_files/maseitz/db.ini"); //TODO: Read note above
$dbh = new PDO($config['dsn'], $config['username'], $config['password']);
$dbh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
return $dbh;
}

//return number of rows matching the given user and passwd.
function authenticate($user, $passwd) {
try {
    $dbh = connectDB();
    $hashed = hash('sha256', $passwd); //Use PHP's hash function, same as sha2()
    $statement = $dbh->prepare("SELECT count(*) FROM lab8_customer ".
                                "where username = :username and password = :password");
    $statement->bindParam(":username", $user);
    $statement->bindParam(":password", $hashed);
    //TODO: bind the password parameter
    $statement->execute();
    $row=$statement->fetch();
    $dbh=null;
    return $row[0];
}catch (PDOException $e) {
    print "Error!" . $e->getMessage() . "<br/>";
    die();
    }
}

function get_accounts($user)
{
//connect to database
//retrieve the data and display
try {
    //TODO: replace ??? to connect to the database
    $dbh = connectDB();
    $statement = $dbh->prepare("SELECT account_no, balance FROM lab8_accounts where username =
    :username ");
    //TODO: replace ??? to bind the username parameter and execute the statement
    $statement->bindParam(":username", $user);
    $statement->execute();
    return $statement->fetchAll();
    $dbh = null;
} catch (PDOException $e) {
    print "Error!" . $e->getMessage() . "<br/>";
    die();
    }
};

function transfer($from, $to, $amount, $user)
{
try {
$dbh = connectDB();
$dbh->beginTransaction();
// check if there are enough balance in the from account
$statement = $dbh->prepare("select balance from lab8_accounts where account_no=:from ");
$statement->bindParam(":from", $from);
$result = $statement->execute();
$row = $statement->fetch();
// if the from account exists
if ($row) {
$currentBalance = $row[0];
if ($currentBalance < $amount) {
$dbh->rollBack();
$dbh = null;
return "Not enough balance in $from";
}
} else {
$dbh->rollBack();
$dbh = null;
return "Account $from does not exist";
}
// withdraw the money from the source account
$statement = $dbh->prepare("update lab8_accounts set balance = balance - :amount " .
"where account_no=:from");
$statement->bindParam(":amount", $amount);
$statement->bindParam(":from", $from);
$statement->execute();
//TODO: bind the parameter and execute the statement
//find the rowcount that has been updated
$rowCount = $statement->rowCount();
if ($rowCount != 1) {
$dbh->rollback();
return "Something is not right because the total number of rows that will be affected is " .
$rowCount;
}
$statement = $dbh->prepare(
    "UPDATE lab8_accounts SET balance = balance + :amount
    WHERE account_no=:to"
);

$statement->bindParam(":amount", $amount);
$statement->bindParam(":to", $to);
$statement->execute();
$rowCount = $statement->rowCount();

if ($rowCount != 1) {
    $dbh->rollBack();
    return "Error occured, destination account not found or updated";
}

$dbh->commit();
return "Money has been transfered successfully";
} catch (Exception $e) {
$dbh->rollBack();
echo "Failed: " . $e->getMessage();
}
}

?>

