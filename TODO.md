# ✅ Project TODOs

---

run this query for student activity to remove duplicate before pushing 
DELETE FROM student_activities
WHERE id NOT IN (
    SELECT MIN(id)
    FROM student_activities
    GROUP BY student_id, activity_id, school_class_id, subject_id
);
---

in student fee transaction if credtt and debt both were more than 0 return validation message in store and update case (done)

for activity add is_hidden for exmaple at first they are all hidden from studetn so that the students dont see result when it became is hidden false then show it (done)

for create and edit activity remove uniqness on name of activity (done)

add another key in setting for student fedabck if it was true then show the form of feedback of student otherwise hide it also do that condition on backend and front end side (done)


test e assign student after chnagig class for the same year or section 


